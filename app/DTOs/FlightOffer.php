<?php

namespace App\DTOs;

/**
 * One normalised search result. Each provider converts its own response into
 * this shape, so the rest of the application never sees supplier formats.
 *
 * Money rule: all prices are integers in "minor units" (cents for USD, so $12.34 is 1234).
 * Never use floats for money, because they cannot store most decimals exactly.
 */
final readonly class FlightOffer
{
    /**
     * @param  list<array<string, mixed>>  $slices  one per leg: origin, destination, departAt,
     *                                              arriveAt, durationMinutes, stops, segments[]
     */
    public function __construct(
        public string $id,
        public string $supplier,
        public string $airlineCode,
        public string $airlineName,
        public string $cabin,
        public string $currency,
        public int $fareMinor,
        public int $taxesMinor,
        public int $supplierFeesMinor,
        public string $baggage,
        public bool $refundable,
        public string $fareConditions,
        public array $slices,
        public int $passengers,
        public int $expiresAt,
        public bool $isDemo,
    ) {}

    /**
     * What we owe the supplier, before the platform service fee.
     *
     * @return int total in minor units (fare + taxes + supplier fees)
     */
    public function supplierTotal(): int
    {
        return $this->fareMinor + $this->taxesMinor + $this->supplierFeesMinor;
    }

    /**
     * Turn the offer into a plain array (for example to store it in the session or cache).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * Rebuild an offer from the array made by toArray(). The array keys must match
     * the constructor parameter names exactly, because they are spread as named arguments.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
