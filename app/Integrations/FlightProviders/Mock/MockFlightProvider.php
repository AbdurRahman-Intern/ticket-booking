<?php

namespace App\Integrations\FlightProviders\Mock;

use App\Contracts\FlightProviderInterface;
use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;
use DateTimeImmutable;

/**
 * DEMONSTRATION DATA ONLY. No airline is contacted and no ticket is real.
 *
 * Results are generated from a hash of the search, so the same search always
 * shows the same flights. To try failure handling, use these passenger surnames:
 *   REJECT    -> the supplier definitely refuses the reservation
 *   UNCERTAIN -> ticket issuance times out (booking goes to reconciliation)
 */
/**
 * A fake supplier used for demos and automated tests, so the whole booking flow can be tried
 * without a real airline contract. It implements the same FlightProviderInterface as real
 * adapters, so the rest of the platform cannot tell the difference (except that every
 * offer is marked isDemo = true). ProviderRegistry maps the "mock" driver to this class.
 */
class MockFlightProvider implements FlightProviderInterface
{
    /** Fictional airlines, so demo fares are never mistaken for real ones. */
    private const AIRLINES = [
        'X1' => 'Demo Silk Air',
        'X2' => 'Demo Pamir Airways',
        'X3' => 'Demo Caspian Wings',
        'X4' => 'Demo Gulf Connect',
    ];

    /** Airports used as connection points on demo flights with stops. */
    private const HUBS = ['DXB', 'IST', 'DOH', 'SHJ'];

    /** Supplier code stored on bookings made through this provider. */
    public function code(): string
    {
        return 'mock';
    }

    /** Name shown in the admin screens. */
    public function name(): string
    {
        return 'Demonstration Provider';
    }

    /**
     * The mock supports every operation.
     *
     * @return list<string>
     */
    public function capabilities(): array
    {
        return ['search', 'revalidate', 'fare_rules', 'reserve', 'ticket', 'cancel', 'refund', 'status'];
    }

    /** True when the capability is in capabilities() (strict comparison). */
    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /**
     * Create nine fake offers for a search.
     *
     * @param  FlightSearchRequest  $request  the search
     * @return list<FlightOffer> the generated offers
     */
    public function search(FlightSearchRequest $request): array
    {
        // The seed is a number made from the legs and cabin. Same search = same seed = same flights.
        $seed = crc32(json_encode([$request->legs, $request->cabin]));
        $offers = [];

        // Build 9 offers; the offer number ($i) changes the airline and the generated values.
        for ($i = 0; $i < 9; $i++) {
            $offers[] = $this->makeOffer($request, $seed, $i);
        }

        return $offers;
    }

    /**
     * Generate one repeatable fake offer.
     *
     * @param  FlightSearchRequest  $request  the search
     * @param  int  $seed  number that makes the result repeatable for the same search
     * @param  int  $i  position of the offer (0-8)
     * @return FlightOffer a demo offer with fare, taxes and flight slices
     */
    private function makeOffer(FlightSearchRequest $request, int $seed, int $i): FlightOffer
    {
        // A tiny repeatable "random" function based on the search and position.
        // $pick("name", min, max) gives a number between min and max. crc32 turns the text into a number,
        // and the % (remainder) squeezes it into the range. Same inputs always give the same answer.
        $pick = fn (string $key, int $min, int $max): int => $min + (crc32("{$seed}:{$i}:{$key}") % ($max - $min + 1));

        // Choose the airline by cycling through the four fictional ones.
        $codes = array_keys(self::AIRLINES);
        $airline = $codes[$i % count($codes)];
        $slices = [];

        // One slice per leg of the trip (one-way = 1, round trip = 2, and so on).
        foreach ($request->legs as $n => $leg) {
            // Number of stops: the list makes 0 stops more likely (40%), 1 stop 40%, 2 stops 20%.
            $stops = [0, 0, 1, 1, 2][$pick("stops{$n}", 0, 4)];
            // Departure time: the requested date at a random hour and a random 5-minute step.
            $start = (new DateTimeImmutable($leg['date']))->setTime($pick("h{$n}", 0, 23), $pick("m{$n}", 0, 11) * 5);
            // $points is the list of airports the flight visits, in order.
            $points = [$leg['origin']];

            // Connection airports: the demo hubs, but never the origin or the destination.
            $hubs = array_values(array_diff(self::HUBS, [$leg['origin'], $leg['destination']]));
            for ($s = 0; $s < $stops; $s++) {
                $points[] = $hubs[($pick("hub{$n}", 0, 3) + $s) % count($hubs)];
            }
            $points[] = $leg['destination'];

            // Walk through the route, creating one segment between each pair of airports.
            $clock = $start;
            $segments = [];
            // Each segment lasts 75 to 260 minutes. $clock is the "current time" on the route.
            for ($s = 0; $s < count($points) - 1; $s++) {
                $minutes = $pick("dur{$n}{$s}", 75, 260);
                $arrive = $clock->modify("+{$minutes} minutes");
                $segments[] = [
                    'flightNumber' => $airline.$pick("fn{$n}{$s}", 100, 899),
                    'origin' => $points[$s],
                    'destination' => $points[$s + 1],
                    // Every segment except the last is followed by a layover of 1 to 4 hours.
                    'departAt' => $clock->format('Y-m-d\TH:i'),
                    'arriveAt' => $arrive->format('Y-m-d\TH:i'),
                    'durationMinutes' => $minutes,
                    'layoverMinutes' => $s < count($points) - 2 ? $pick("lay{$n}{$s}", 60, 240) : 0,
                ];
                // Move the clock forward by the layover so the next segment departs later.
                $clock = $arrive->modify('+'.end($segments)['layoverMinutes'].' minutes');
            }

            // The slice summarises the whole leg: first take-off, last landing, number of stops.
            $slices[] = [
                'origin' => $leg['origin'],
                'destination' => $leg['destination'],
                'departAt' => $segments[0]['departAt'],
                'arriveAt' => end($segments)['arriveAt'],
                // Demo simplification: all times share one time zone.
                'durationMinutes' => (int) (($clock->getTimestamp() - $start->getTimestamp()) / 60),
                'stops' => $stops,
                'segments' => $segments,
            ];
        }

        // Money: everything below is in integer minor units, using intdiv() (whole-number division)
        // so no floats or rounding surprises appear. A fare is base price x cabin factor (percent).
        $cabinFactor = ['economy' => 100, 'premium_economy' => 160, 'business' => 320, 'first' => 520][$request->cabin];
        // Price per adult for the whole trip (multiplied by the number of legs).
        $perAdult = intdiv($pick('fare', 11000, 42000) * $cabinFactor, 100) * count($request->legs);
        // Demo fares in AFN are simply generated on a larger scale. This is NOT a currency conversion.
        $scale = $request->currency === 'AFN' ? 70 : 1;
        // Children pay 75% and infants 10% of the adult price. Taxes are added as 14% of the fare below.
        $fare = ($perAdult * $request->adults + intdiv($perAdult * 75, 100) * $request->children + intdiv($perAdult * 10, 100) * $request->infants) * $scale;
        // Randomly decide whether this fare is refundable.
        $refundable = $pick('ref', 0, 1) === 1;

        // The offer id is a hash of the search and position, so it is stable and cannot clash with real ids.
        // Offers expire after 20 minutes (revalidate() checks this).
        return new FlightOffer(
            id: 'mock_'.substr(hash('sha256', json_encode([$request, $i])), 0, 32),
            supplier: $this->code(),
            airlineCode: $airline,
            airlineName: self::AIRLINES[$airline],
            cabin: $request->cabin,
            currency: $request->currency,
            fareMinor: $fare,
            taxesMinor: intdiv($fare * 14, 100),
            supplierFeesMinor: 0,
            baggage: ['20 kg', '25 kg', '30 kg', '40 kg'][$pick('bag', 0, 3)],
            refundable: $refundable,
            fareConditions: $refundable ? 'Refundable before departure. Supplier penalties may apply.' : 'Non-refundable fare. Changes subject to supplier approval.',
            slices: $slices,
            passengers: $request->passengerCount(),
            expiresAt: time() + 20 * 60,
            isDemo: true,
        );
    }

    /**
     * Re-check an offer before booking. The demo price never changes.
     *
     * @param  FlightOffer  $offer  the offer
     * @return FlightOffer|null the same offer, or null once it has expired
     */
    public function revalidate(FlightOffer $offer): ?FlightOffer
    {
        // The demo fare never changes; it is only unavailable after it expires.
        return $offer->expiresAt > time() ? $offer : null;
    }

    /**
     * Return demo fare rules text.
     *
     * @param  FlightOffer  $offer  the offer
     */
    public function fareRules(FlightOffer $offer): string
    {
        return 'DEMO FARE RULES. '.$offer->fareConditions;
    }

    /**
     * Pretend to reserve seats.
     *
     * @param  BookingRequest  $request  the booking details
     * @return BookingResult RESERVED with a fake PNR, or FAILED for the test surname REJECT
     */
    public function createReservation(BookingRequest $request): BookingResult
    {
        // Test trick: a passenger with the surname REJECT makes the demo supplier refuse the booking.
        if ($this->hasSurname($request, 'REJECT')) {
            return BookingResult::failed('Demo supplier rejected the reservation.');
        }

        // The PNR (airline booking code) is made from the booking reference, so it is always the same one.
        return new BookingResult(BookingResult::RESERVED, $this->pnr($request), 'DEMO-'.$request->reference);
    }

    /**
     * Pretend to issue tickets.
     *
     * @param  BookingRequest  $request  the booking details
     * @param  string  $pnr  the reservation code
     * @return BookingResult TICKETED, or UNCERTAIN for the test surname UNCERTAIN
     */
    public function issueTicket(BookingRequest $request, string $pnr): BookingResult
    {
        // Test trick: surname UNCERTAIN simulates a timeout, so the booking goes to reconciliation.
        if ($this->hasSurname($request, 'UNCERTAIN')) {
            return BookingResult::uncertain('Demo supplier timed out while issuing the ticket.');
        }

        return $this->ticketed($request, $pnr);
    }

    /**
     * Report the real state of a booking (used to resolve "uncertain" results).
     *
     * @param  BookingRequest  $request  the booking details
     * @param  string|null  $pnr  reservation code, if we have one
     * @param  string|null  $supplierReference  not used by the mock
     * @return BookingResult always TICKETED in this simulation
     */
    public function bookingStatus(BookingRequest $request, ?string $pnr, ?string $supplierReference = null): BookingResult
    {
        // In this simulation a timed-out ticket request had in fact succeeded.
        return $this->ticketed($request, $pnr ?? $this->pnr($request));
    }

    /**
     * Pretend to cancel a reservation. Always succeeds.
     *
     * @param  string  $pnr  the reservation code
     * @param  string|null  $supplierReference  not used by the mock
     */
    public function cancelReservation(string $pnr, ?string $supplierReference = null): BookingResult
    {
        return new BookingResult(BookingResult::CANCELLED, $pnr);
    }

    /**
     * Pretend to refund a ticketed booking. Always succeeds, no money moves.
     *
     * @param  string  $pnr  the reservation code
     * @param  string|null  $supplierReference  not used by the mock
     */
    public function requestRefund(string $pnr, ?string $supplierReference = null): BookingResult
    {
        return new BookingResult(BookingResult::CANCELLED, $pnr);
    }

    /** Always succeeds: nothing to connect to. */
    public function testConnection(): void
    {
        // The mock runs inside the application, so there is nothing to connect to.
    }

    /**
     * Build a fake "ticketed" result with one fake ticket number per passenger.
     *
     * @param  BookingRequest  $request  the booking details
     * @param  string  $pnr  the reservation code
     */
    private function ticketed(BookingRequest $request, string $pnr): BookingResult
    {
        // One ticket number per passenger, in the same order as the passengers.
        $numbers = [];
        foreach (array_keys($request->passengers) as $i) {
            // "DEMO" prefix makes it impossible to confuse with a real e-ticket number.
            $numbers[] = 'DEMO-'.strtoupper(substr(hash('sha256', $request->reference.$i), 0, 10));
        }

        return new BookingResult(BookingResult::TICKETED, $pnr, 'DEMO-'.$request->reference, $numbers);
    }

    /** Make a stable 6-letter fake PNR from the booking reference. */
    private function pnr(BookingRequest $request): string
    {
        return strtoupper(substr(hash('sha256', $request->reference), 0, 6));
    }

    /**
     * True when any passenger has the given surname (case-insensitive). Used for the test triggers.
     *
     * @param  BookingRequest  $request  the booking details
     * @param  string  $surname  uppercase surname to look for
     */
    private function hasSurname(BookingRequest $request, string $surname): bool
    {
        return in_array($surname, array_map(fn ($p) => strtoupper($p['last_name']), $request->passengers), true);
    }
}
