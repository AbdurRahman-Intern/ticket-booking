<?php

namespace App\DTOs;

/** A validated, typed flight search. Every provider receives exactly this. */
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

    /** @param array<string, mixed> $data already validated input */
    public static function fromArray(array $data, string $currency = 'USD'): self
    {
        $trip = $data['trip_type'];

        $legs = $trip === 'multi_city'
            ? array_values($data['legs'])
            : [['origin' => $data['origin'], 'destination' => $data['destination'], 'date' => $data['depart_date']]];

        if ($trip === 'round_trip') {
            $legs[] = ['origin' => $data['destination'], 'destination' => $data['origin'], 'date' => $data['return_date']];
        }

        return new self($trip, $legs, (int) $data['adults'], (int) ($data['children'] ?? 0), (int) ($data['infants'] ?? 0), $data['cabin'], $currency);
    }

    public function passengerCount(): int
    {
        return $this->adults + $this->children + $this->infants;
    }
}
