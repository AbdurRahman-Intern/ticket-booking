<?php

namespace App\DTOs;

/** Outcome of a supplier operation. "uncertain" means: we do not know. */
final readonly class BookingResult
{
    public const RESERVED = 'reserved';
    public const TICKETED = 'ticketed';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';
    public const UNCERTAIN = 'uncertain';

    /** @param list<string> $ticketNumbers one per passenger, same order */
    public function __construct(
        public string $status,
        public ?string $pnr = null,
        public ?string $supplierReference = null,
        public array $ticketNumbers = [],
        public ?string $message = null,
    ) {}

    public static function failed(string $message): self
    {
        return new self(self::FAILED, message: $message);
    }

    public static function uncertain(string $message): self
    {
        return new self(self::UNCERTAIN, message: $message);
    }
}
