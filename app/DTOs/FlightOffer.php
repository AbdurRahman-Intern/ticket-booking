<?php

namespace App\DTOs;

/**
 * One normalised search result. Each provider converts its own response into
 * this shape, so the rest of the application never sees supplier formats.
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

    /** What we owe the supplier, before the platform service fee. */
    public function supplierTotal(): int
    {
        return $this->fareMinor + $this->taxesMinor + $this->supplierFeesMinor;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
