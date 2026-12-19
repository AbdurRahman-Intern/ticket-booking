<?php

namespace App\DTOs;

/**
 * Outcome of a supplier operation. "uncertain" means: we do not know.
 * Every provider reports back in this one shape, so the booking code can treat all
 * suppliers the same way.
 */
final readonly class BookingResult
{
    // The possible outcomes. UNCERTAIN is used when the supplier did not answer clearly
    // (for example a timeout): the booking may or may not exist and must be checked later.
    public const RESERVED = 'reserved';
    public const TICKETED = 'ticketed';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';
    public const UNCERTAIN = 'uncertain';

    /**
     * @param  string  $status  one of the status constants above
     * @param  string|null  $pnr  airline booking code (Passenger Name Record), if any
     * @param  string|null  $supplierReference  the supplier's own id (for example an order id)
     * @param  list<string>  $ticketNumbers  one per passenger, same order
     * @param  string|null  $message  human-readable explanation, mostly for failures
     */
    public function __construct(
        public string $status,
        public ?string $pnr = null,
        public ?string $supplierReference = null,
        public array $ticketNumbers = [],
        public ?string $message = null,
    ) {}

    /**
     * Shortcut to build a "failed" result: the supplier clearly refused or something clearly broke.
     *
     * @param  string  $message  why it failed
     */
    public static function failed(string $message): self
    {
        return new self(self::FAILED, message: $message);
    }

    /**
     * Shortcut to build an "uncertain" result: we do not know whether it worked.
     *
     * @param  string  $message  what happened (for example "timeout")
     */
    public static function uncertain(string $message): self
    {
        return new self(self::UNCERTAIN, message: $message);
    }
}
