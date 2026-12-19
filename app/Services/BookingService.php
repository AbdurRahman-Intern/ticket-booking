<?php

namespace App\Services;

use App\DTOs\BookingResult;
use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Exceptions\BusinessException;
use App\Integrations\FlightProviders\ProviderRegistry;
use App\Models\Booking;
use App\Models\Passenger;
use App\Models\User;
use App\Support\Reference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates a booking for an agency user (the "book now" step of the flow).
 *
 * Order of events: check the fare is still valid -> recalculate the price on the server ->
 * save the booking and hold the money in the wallet (one transaction) -> ask the supplier
 * (airline/GDS) to reserve the seats -> optionally issue the ticket straight away.
 * Money is only ever held here, never taken: WalletService::capture() does that later,
 * when the ticket is confirmed (see TicketingService).
 */
class BookingService
{
    /**
     * Laravel fills these helpers in automatically (dependency injection).
     *
     * @param  ProviderRegistry  $providers  finds the right supplier connector for an offer
     * @param  FlightSearchService  $search  gives us back the cached offer found during search
     * @param  FlightPricingService  $pricing  works out the price breakdown in minor units
     * @param  WalletService  $wallets  the only class allowed to move money
     * @param  TicketingService  $ticketing  talks to the supplier and handles reserve/issue results
     */
    public function __construct(
        private ProviderRegistry $providers,
        private FlightSearchService $search,
        private FlightPricingService $pricing,
        private WalletService $wallets,
        private TicketingService $ticketing,
    ) {}

    /**
     * Revalidate -> recalculate -> hold funds -> reserve -> (optionally) ticket.
     *
     * This is the main entry point of the booking flow. It throws a BusinessException with a
     * friendly message when the fare is gone, the price changed, or the wallet is too low.
     *
     * @param  User  $user  the logged-in agency user making the booking
     * @param  array<string, mixed>  $data  validated: offer_id, idempotency_key, expected_total,
     *                                      contact_email, contact_phone, passengers[], issue_now
     * @return Booking the saved booking (status Reserved, Ticketed, Failed or "uncertain")
     */
    public function book(User $user, array $data): Booking
    {
        // Idempotency check: the same idempotency_key means the same click, so we give back the
        // booking we already made instead of creating (and charging for) a second one.
        if ($existing = $this->existing($user, $data['idempotency_key'])) {
            return $existing;
        }

        // Load the offer saved during search. If the cache entry is gone the fare is too old.
        $cached = $this->search->find($data['offer_id']) ?? throw new BusinessException('This fare has expired. Please search again.');
        // Pick the supplier connector that owns this offer.
        $provider = $this->providers->for($cached['offer']->supplier);
        // Ask the supplier to confirm the fare is still sellable (only if the supplier offers
        // that call); otherwise we trust the cached offer.
        $offer = $provider->supports('revalidate') ? $provider->revalidate($cached['offer']) : $cached['offer'];

        // The supplier answered "no longer available".
        if ($offer === null) {
            throw new BusinessException('This fare is no longer available. Please search again.');
        }

        // Make sure the passengers typed in the form are the same mix (adults/children/infants)
        // that was searched, because the price depends on it.
        $this->assertTravellersMatch($cached['travellers'], $data['passengers']);
        // Recalculate the price on the server from the revalidated offer (all integer minor units).
        $price = $this->pricing->breakdown($offer, $user->agency_id);

        // Compare with what the user saw on screen. The browser's number is only used to detect a change, never to charge.
        if ($price['total'] !== (int) $data['expected_total']) {
            throw new BusinessException('The price changed. Please search again and review the new fare.');
        }

        // The try/catch below handles a rare race: two identical requests passing the check above
        // at the same moment. The database unique index stops the second insert.
        try {
            // Booking row and fund hold succeed or fail together.
            $booking = DB::transaction(function () use ($user, $data, $offer, $price) {
                // Save the booking as Pending with a full snapshot of the price, so later changes to
                // fee rules never alter what this customer was quoted.
                $booking = Booking::create([
                    'reference' => Reference::make('BKG'),
                    'agency_id' => $user->agency_id,
                    'created_by' => $user->id,
                    'idempotency_key' => $data['idempotency_key'],
                    'supplier_code' => $offer->supplier,
                    'airline_code' => $offer->airlineCode,
                    'airline_name' => $offer->airlineName,
                    'status' => BookingStatus::Pending,
                    'origin' => $offer->slices[0]['origin'],
                    'destination' => $offer->slices[0]['destination'],
                    'departure_at' => $offer->slices[0]['departAt'],
                    'offer' => $offer->toArray(),
                    'currency' => $price['currency'],
                    'fare_minor' => $price['fare'],
                    'taxes_minor' => $price['taxes'],
                    'supplier_fees_minor' => $price['supplierFees'],
                    'service_fee_minor' => $price['serviceFee'],
                    'total_minor' => $price['total'],
                    'fee_rule' => $price['rule'],
                    'contact_email' => $data['contact_email'],
                    'contact_phone' => $data['contact_phone'],
                    'is_demo' => $offer->isDemo,
                ]);

                // Save every passenger on the booking and also in the agency's passenger directory.
                foreach ($data['passengers'] as $input) {
                    // Only the personal-detail fields (not 'type') belong in the directory record.
                    $person = Arr::only($input, ['title', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'nationality', 'passport_number', 'passport_country', 'passport_expiry']);
                    // Create or update the reusable directory entry for this traveller.
                    $saved = $this->savePassenger($user->agency_id, $person);
                    // Copy the details onto the booking itself (a snapshot) and link to the directory entry.
                    $booking->passengers()->create([...$person, 'type' => $input['type'], 'agency_id' => $user->agency_id, 'passenger_id' => $saved->id]);
                }

                // Move the total from "available" to "reserved" in the wallet. If the wallet is too low
                // this throws, the transaction rolls back and the booking row above disappears too.
                $this->wallets->reserve($booking);

                return $booking;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Another request with the same key won the race: return its booking if we can find it.
            return $this->existing($user, $data['idempotency_key']) ?? throw $exception;
        }

        // Leave a trail of who created which booking.
        AuditLogger::log('booking.created', $booking->reference);

        // Supplier calls happen OUTSIDE the transaction so no lock is held while waiting.
        // The wrapper in TicketingService turns supplier errors/timeouts into a result object.
        $result = $this->ticketing->call(fn () => $provider->createReservation($this->ticketing->requestFor($booking)));

        // Definite refusal: the supplier clearly said no, so the held money is given back.
        if ($result->status === BookingResult::FAILED) {
            return $this->ticketing->fail($booking, $result->message ?? 'The reservation was refused.');
        }

        // Anything that is neither failed nor reserved (e.g. a timeout) is unknown. We must NOT
        // release the money yet because the supplier may still have created the booking.
        if ($result->status !== BookingResult::RESERVED) {
            return $this->ticketing->uncertain($booking, $result->message);
        }

        // Success: store the airline's booking code (PNR) and supplier reference, mark as Reserved.
        $booking->update(['status' => BookingStatus::Reserved, 'pnr' => $result->pnr, 'supplier_reference' => $result->supplierReference]);

        // Issue the ticket immediately only if requested AND the user is allowed to issue tickets.
        if (($data['issue_now'] ?? false) && $user->can(Permission::IssueTickets->value)) {
            return $this->ticketing->issue($booking);
        }

        return $booking;
    }

    /**
     * Finds a booking this agency already created with the given idempotency key.
     *
     * Used so repeated submissions of the same form do not create duplicate bookings.
     *
     * @param  User  $user  the user whose agency we search within
     * @param  string  $key  the unique key generated by the booking form
     * @return Booking|null the earlier booking, or null if this is a new request
     */
    private function existing(User $user, string $key): ?Booking
    {
        return Booking::where('agency_id', $user->agency_id)->where('idempotency_key', $key)->first();
    }

    /**
     * The passenger list must match what was priced.
     *
     * Prevents someone searching for 1 adult and then booking 3 adults at the 1-adult price.
     * Throws a BusinessException when the counts differ.
     *
     * @param  array  $expected  counts per passenger type from the search, e.g. ['adult' => 2]
     * @param  array  $passengers  the passenger rows submitted in the booking form
     */
    private function assertTravellersMatch(array $expected, array $passengers): void
    {
        // Count submitted passengers per type, e.g. ['adult' => 2, 'child' => 1].
        $actual = array_count_values(array_column($passengers, 'type'));

        // Every searched type must appear exactly as many times as it was searched for.
        foreach ($expected as $type => $count) {
            if (($actual[$type] ?? 0) !== $count) {
                throw new BusinessException('Passenger types do not match the searched fare.');
            }
        }
    }

    /**
     * Keep the agency's passenger directory up to date for repeat travellers.
     *
     * @param  int  $agencyId  the agency that owns the directory
     * @param  array  $person  personal details (name, date of birth, passport and so on)
     * @return Passenger the existing entry (refreshed with new details) or a newly created one
     */
    private function savePassenger(int $agencyId, array $person): Passenger
    {
        // Treat same first name + last name + date of birth within this agency as the same person.
        $match = Passenger::where('agency_id', $agencyId)
            ->where('first_name', $person['first_name'])
            ->where('last_name', $person['last_name'])
            ->whereDate('date_of_birth', $person['date_of_birth'])
            ->first();

        // Known traveller: refresh their details (e.g. a renewed passport).
        if ($match) {
            $match->update($person);

            return $match;
        }

        // New traveller: add them to the directory.
        return Passenger::create([...$person, 'agency_id' => $agencyId]);
    }
}
