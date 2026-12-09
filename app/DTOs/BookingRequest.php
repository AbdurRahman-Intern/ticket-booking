<?php

namespace App\DTOs;

/** What a provider needs to create a reservation. */
final readonly class BookingRequest
{
    /** @param list<array<string, mixed>> $passengers */
    public function __construct(
        public string $reference,   // our booking reference, doubles as idempotency key
        public FlightOffer $offer,
        public array $passengers,
        public string $contactEmail,
        public string $contactPhone,
    ) {}
}
