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
 */
interface FlightProviderInterface
{
    public function code(): string;

    public function name(): string;

    public function supports(string $capability): bool;

    /** @return list<string> */
    public function capabilities(): array;

    /** @return list<FlightOffer> */
    public function search(FlightSearchRequest $request): array;

    /** Confirm price and seats. Returns null when the fare is no longer available. */
    public function revalidate(FlightOffer $offer): ?FlightOffer;

    public function fareRules(FlightOffer $offer): string;

    public function createReservation(BookingRequest $request): BookingResult;

    public function issueTicket(BookingRequest $request, string $pnr): BookingResult;

    public function cancelReservation(string $pnr): BookingResult;

    public function requestRefund(string $pnr): BookingResult;

    /** Used for reconciliation: what really happened at the supplier? */
    public function bookingStatus(BookingRequest $request, ?string $pnr): BookingResult;

    /** A real round-trip to the supplier. Throws when the connection fails. */
    public function testConnection(): void;
}
