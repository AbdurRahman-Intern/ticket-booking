<?php

namespace App\DTOs;

/**
 * A validated, typed flight search. Every provider receives exactly this.
 * It is built from the (already validated) form input by fromArray().
 */
final readonly class FlightSearchRequest
{
    /**
     * @param  list<array{origin: string, destination: string, date: string}>  $legs
     *                                                                       one-way = 1 leg, round-trip = 2, multi-city = 2..5
     */
    public function __construct(
        public string $tripType,
        public array $legs,
        public int $adults,
        public int $children,
        public int $infants,
        public string $cabin,
        public string $currency = 'USD',
    ) {}

    /**
     * Build a search from validated form data.
     *
     * @param  array<string, mixed>  $data  already validated input
     * @param  string  $currency  currency to price the results in
     */
    public static function fromArray(array $data, string $currency = 'USD'): self
    {
        $trip = $data['trip_type'];

        // Multi-city sends its own list of legs. Otherwise there is one outbound leg.
        $legs = $trip === 'multi_city'
            ? array_values($data['legs'])
            : [['origin' => $data['origin'], 'destination' => $data['destination'], 'date' => $data['depart_date']]];

        // Round trip: add the way back as a second leg (origin and destination swapped).
        if ($trip === 'round_trip') {
            $legs[] = ['origin' => $data['destination'], 'destination' => $data['origin'], 'date' => $data['return_date']];
        }

        // Children and infants are optional in the form, so they default to 0.
        return new self($trip, $legs, (int) $data['adults'], (int) ($data['children'] ?? 0), (int) ($data['infants'] ?? 0), $data['cabin'], $currency);
    }

    /**
     * Total number of travellers.
     *
     * @return int adults + children + infants
     */
    public function passengerCount(): int
    {
        return $this->adults + $this->children + $this->infants;
    }
}
