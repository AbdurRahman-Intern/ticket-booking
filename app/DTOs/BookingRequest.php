<?php

namespace App\DTOs;

/**
 * What a provider needs to create a reservation.
 *
 * A DTO (data transfer object) is a simple, read-only box of data passed between layers.
 * Because it is "readonly", nothing can change it after it is created.
 */
final readonly class BookingRequest
{
    /**
     * @param  string  $reference  our own booking reference
     * @param  FlightOffer  $offer  the offer the customer chose
     * @param  list<array<string, mixed>>  $passengers  passenger details, one entry per traveller
     * @param  string  $contactEmail  contact email sent to the supplier
     * @param  string  $contactPhone  contact phone sent to the supplier
     */
    public function __construct(
        public string $reference,   // our booking reference, doubles as idempotency key
        public FlightOffer $offer,
        public array $passengers,
        public string $contactEmail,
        public string $contactPhone,
    ) {}
}
