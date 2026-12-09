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

class BookingService
{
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
     * @param  array<string, mixed>  $data  validated: offer_id, idempotency_key, expected_total,
     *                                      contact_email, contact_phone, passengers[], issue_now
     */
    public function book(User $user, array $data): Booking
    {
        // A double click or page resubmission returns the first booking.
        if ($existing = $this->existing($user, $data['idempotency_key'])) {
            return $existing;
        }

        $cached = $this->search->find($data['offer_id']) ?? throw new BusinessException('This fare has expired. Please search again.');
        $provider = $this->providers->for($cached['offer']->supplier);
        $offer = $provider->supports('revalidate') ? $provider->revalidate($cached['offer']) : $cached['offer'];

        if ($offer === null) {
            throw new BusinessException('This fare is no longer available. Please search again.');
        }

        $this->assertTravellersMatch($cached['travellers'], $data['passengers']);
        $price = $this->pricing->breakdown($offer, $user->agency_id);

        // The browser's number is only used to detect a change, never to charge.
        if ($price['total'] !== (int) $data['expected_total']) {
            throw new BusinessException('The price changed. Please search again and review the new fare.');
        }

        try {
            // Booking row and fund hold succeed or fail together.
            $booking = DB::transaction(function () use ($user, $data, $offer, $price) {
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

                foreach ($data['passengers'] as $input) {
                    $person = Arr::only($input, ['title', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'nationality', 'passport_number', 'passport_country', 'passport_expiry']);
                    $saved = $this->savePassenger($user->agency_id, $person);
                    $booking->passengers()->create([...$person, 'type' => $input['type'], 'agency_id' => $user->agency_id, 'passenger_id' => $saved->id]);
                }

                $this->wallets->reserve($booking);

                return $booking;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->existing($user, $data['idempotency_key']) ?? throw $exception;
        }

        AuditLogger::log('booking.created', $booking->reference);

        // Supplier calls happen OUTSIDE the transaction so no lock is held while waiting.
        $result = $this->ticketing->call(fn () => $provider->createReservation($this->ticketing->requestFor($booking)));

        if ($result->status === BookingResult::FAILED) {
            return $this->ticketing->fail($booking, $result->message ?? 'The reservation was refused.');
        }

        if ($result->status !== BookingResult::RESERVED) {
            return $this->ticketing->uncertain($booking, $result->message);
        }

        $booking->update(['status' => BookingStatus::Reserved, 'pnr' => $result->pnr, 'supplier_reference' => $result->supplierReference]);

        if (($data['issue_now'] ?? false) && $user->can(Permission::IssueTickets->value)) {
            return $this->ticketing->issue($booking);
        }

        return $booking;
    }

    private function existing(User $user, string $key): ?Booking
    {
        return Booking::where('agency_id', $user->agency_id)->where('idempotency_key', $key)->first();
    }

    /** The passenger list must match what was priced. */
    private function assertTravellersMatch(array $expected, array $passengers): void
    {
        $actual = array_count_values(array_column($passengers, 'type'));

        foreach ($expected as $type => $count) {
            if (($actual[$type] ?? 0) !== $count) {
                throw new BusinessException('Passenger types do not match the searched fare.');
            }
        }
    }

    /** Keep the agency's passenger directory up to date for repeat travellers. */
    private function savePassenger(int $agencyId, array $person): Passenger
    {
        $match = Passenger::where('agency_id', $agencyId)
            ->where('first_name', $person['first_name'])
            ->where('last_name', $person['last_name'])
            ->whereDate('date_of_birth', $person['date_of_birth'])
            ->first();

        if ($match) {
            $match->update($person);

            return $match;
        }

        return Passenger::create([...$person, 'agency_id' => $agencyId]);
    }
}
