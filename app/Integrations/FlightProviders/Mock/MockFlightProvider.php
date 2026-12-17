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
class MockFlightProvider implements FlightProviderInterface
{
    /** Fictional airlines, so demo fares are never mistaken for real ones. */
    private const AIRLINES = [
        'X1' => 'Demo Silk Air',
        'X2' => 'Demo Pamir Airways',
        'X3' => 'Demo Caspian Wings',
        'X4' => 'Demo Gulf Connect',
    ];

    private const HUBS = ['DXB', 'IST', 'DOH', 'SHJ'];

    public function code(): string
    {
        return 'mock';
    }

    public function name(): string
    {
        return 'Demonstration Provider';
    }

    public function capabilities(): array
    {
        return ['search', 'revalidate', 'fare_rules', 'reserve', 'ticket', 'cancel', 'refund', 'status'];
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    public function search(FlightSearchRequest $request): array
    {
        $seed = crc32(json_encode([$request->legs, $request->cabin]));
        $offers = [];

        for ($i = 0; $i < 9; $i++) {
            $offers[] = $this->makeOffer($request, $seed, $i);
        }

        return $offers;
    }

    private function makeOffer(FlightSearchRequest $request, int $seed, int $i): FlightOffer
    {
        // A tiny repeatable "random" function based on the search and position.
        $pick = fn (string $key, int $min, int $max): int => $min + (crc32("{$seed}:{$i}:{$key}") % ($max - $min + 1));

        $codes = array_keys(self::AIRLINES);
        $airline = $codes[$i % count($codes)];
        $slices = [];

        foreach ($request->legs as $n => $leg) {
            $stops = [0, 0, 1, 1, 2][$pick("stops{$n}", 0, 4)];
            $start = (new DateTimeImmutable($leg['date']))->setTime($pick("h{$n}", 0, 23), $pick("m{$n}", 0, 11) * 5);
            $points = [$leg['origin']];

            $hubs = array_values(array_diff(self::HUBS, [$leg['origin'], $leg['destination']]));
            for ($s = 0; $s < $stops; $s++) {
                $points[] = $hubs[($pick("hub{$n}", 0, 3) + $s) % count($hubs)];
            }
            $points[] = $leg['destination'];

            $clock = $start;
            $segments = [];
            for ($s = 0; $s < count($points) - 1; $s++) {
                $minutes = $pick("dur{$n}{$s}", 75, 260);
                $arrive = $clock->modify("+{$minutes} minutes");
                $segments[] = [
                    'flightNumber' => $airline.$pick("fn{$n}{$s}", 100, 899),
                    'origin' => $points[$s],
                    'destination' => $points[$s + 1],
                    'departAt' => $clock->format('Y-m-d\TH:i'),
                    'arriveAt' => $arrive->format('Y-m-d\TH:i'),
                    'durationMinutes' => $minutes,
                    'layoverMinutes' => $s < count($points) - 2 ? $pick("lay{$n}{$s}", 60, 240) : 0,
                ];
                $clock = $arrive->modify('+'.end($segments)['layoverMinutes'].' minutes');
            }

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

        $cabinFactor = ['economy' => 100, 'premium_economy' => 160, 'business' => 320, 'first' => 520][$request->cabin];
        $perAdult = intdiv($pick('fare', 11000, 42000) * $cabinFactor, 100) * count($request->legs);
        // Demo fares in AFN are simply generated on a larger scale. This is NOT a currency conversion.
        $scale = $request->currency === 'AFN' ? 70 : 1;
        $fare = ($perAdult * $request->adults + intdiv($perAdult * 75, 100) * $request->children + intdiv($perAdult * 10, 100) * $request->infants) * $scale;
        $refundable = $pick('ref', 0, 1) === 1;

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

    public function revalidate(FlightOffer $offer): ?FlightOffer
    {
        // The demo fare never changes; it is only unavailable after it expires.
        return $offer->expiresAt > time() ? $offer : null;
    }

    public function fareRules(FlightOffer $offer): string
    {
        return 'DEMO FARE RULES. '.$offer->fareConditions;
    }

    public function createReservation(BookingRequest $request): BookingResult
    {
        if ($this->hasSurname($request, 'REJECT')) {
            return BookingResult::failed('Demo supplier rejected the reservation.');
        }

        return new BookingResult(BookingResult::RESERVED, $this->pnr($request), 'DEMO-'.$request->reference);
    }

    public function issueTicket(BookingRequest $request, string $pnr): BookingResult
    {
        if ($this->hasSurname($request, 'UNCERTAIN')) {
            return BookingResult::uncertain('Demo supplier timed out while issuing the ticket.');
        }

        return $this->ticketed($request, $pnr);
    }

    public function bookingStatus(BookingRequest $request, ?string $pnr, ?string $supplierReference = null): BookingResult
    {
        // In this simulation a timed-out ticket request had in fact succeeded.
        return $this->ticketed($request, $pnr ?? $this->pnr($request));
    }

    public function cancelReservation(string $pnr, ?string $supplierReference = null): BookingResult
    {
        return new BookingResult(BookingResult::CANCELLED, $pnr);
    }

    public function requestRefund(string $pnr, ?string $supplierReference = null): BookingResult
    {
        return new BookingResult(BookingResult::CANCELLED, $pnr);
    }

    public function testConnection(): void
    {
        // The mock runs inside the application, so there is nothing to connect to.
    }

    private function ticketed(BookingRequest $request, string $pnr): BookingResult
    {
        $numbers = [];
        foreach (array_keys($request->passengers) as $i) {
            // "DEMO" prefix makes it impossible to confuse with a real e-ticket number.
            $numbers[] = 'DEMO-'.strtoupper(substr(hash('sha256', $request->reference.$i), 0, 10));
        }

        return new BookingResult(BookingResult::TICKETED, $pnr, 'DEMO-'.$request->reference, $numbers);
    }

    private function pnr(BookingRequest $request): string
    {
        return strtoupper(substr(hash('sha256', $request->reference), 0, 6));
    }

    private function hasSurname(BookingRequest $request, string $surname): bool
    {
        return in_array($surname, array_map(fn ($p) => strtoupper($p['last_name']), $request->passengers), true);
    }
}
