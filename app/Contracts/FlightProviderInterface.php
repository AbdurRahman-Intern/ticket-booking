<?php

namespace App\Contracts;

use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\DTOs\FlightSearchRequest;

/**
 * The contract every airline / GDS adapter implements.
 *
 * Providers differ, so always check supports() before calling an optional
 * operation. Capabilities: search, revalidate, fare_rules, reserve, ticket,
 * cancel, refund, status.
 *
 * How it fits in the platform: the booking code only talks to this interface, never to a
 * specific supplier. That is why a new supplier can be added without touching the rest.
 */
interface FlightProviderInterface
{
    /** Short unique supplier code, for example "duffel" or "mock". */
    public function code(): string;

    /** Human-readable supplier name. */
    public function name(): string;

    /** True when the supplier can do the named capability (see the list above). */
    public function supports(string $capability): bool;

    /**
     * The list of capability names this adapter offers.
     *
     * @return list<string>
     */
    public function capabilities(): array;

    /**
     * Search for flights.
     *
     * @return list<FlightOffer> normalised results
     */
    public function search(FlightSearchRequest $request): array;

    /** Confirm price and seats. Returns null when the fare is no longer available. */
    public function revalidate(FlightOffer $offer): ?FlightOffer;

    /** Return the fare rules / conditions as plain text. */
    public function fareRules(FlightOffer $offer): string;

    /** Hold seats / create the booking at the supplier (not yet ticketed). */
    public function createReservation(BookingRequest $request): BookingResult;

    /** Issue the ticket for a reservation made earlier (this is when money is normally spent). */
    public function issueTicket(BookingRequest $request, string $pnr): BookingResult;

    /** $supplierReference is the supplier's own id saved on the booking (e.g. an order id), when the adapter needs one. */
    public function cancelReservation(string $pnr, ?string $supplierReference = null): BookingResult;

    /** Ask the supplier to refund a ticketed booking. Same parameters as cancelReservation(). */
    public function requestRefund(string $pnr, ?string $supplierReference = null): BookingResult;

    /** Used for reconciliation: what really happened at the supplier? */
    public function bookingStatus(BookingRequest $request, ?string $pnr, ?string $supplierReference = null): BookingResult;

    /** A real round-trip to the supplier. Throws when the connection fails. */
    public function testConnection(): void;
}
