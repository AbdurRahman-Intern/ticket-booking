<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is ALWAYS an integer number of minor units (cents / pul): $250.00 = 25000.
 * Floats are never used, because 0.1 + 0.2 !== 0.3 and accounting must be exact.
 */
final class Money
{
    /** Convert user input such as "1,250.5" into 125050 without touching floats. */
    public static function parse(string|int $amount): int
    {
        $clean = str_replace([',', ' '], '', (string) $amount);

        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $clean, $parts)) {
            throw new InvalidArgumentException("Invalid money amount: {$amount}");
        }

        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /** 125050 -> "1,250.50" (display only). */
    public static function format(int $minor, string $currency = ''): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $text = $sign.number_format(intdiv($minor, 100)).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);

        return $currency === '' ? $text : "{$currency} {$text}";
    }

    /**
     * Percentage in basis points (1% = 100), rounded half-up using integers only.
     */
    public static function percentage(int $minor, int $basisPoints): int
    {
        return intdiv($minor * $basisPoints + 5000, 10000);
    }
}
