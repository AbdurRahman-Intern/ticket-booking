<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is ALWAYS an integer number of minor units (cents / pul): $250.00 = 25000.
 * Floats are never used, because 0.1 + 0.2 !== 0.3 and accounting must be exact.
 */
final class Money
{
    /**
     * Convert user input such as "1,250.5" into 125050 without touching floats.
     *
     * Throws an InvalidArgumentException when the text is not a valid amount
     * (letters, negative numbers, more than 2 decimals, more than 12 whole digits).
     *
     * @param  string|int  $amount  the amount typed by the user, in major units (dollars)
     * @return int the amount in minor units (cents)
     */
    public static function parse(string|int $amount): int
    {
        // Remove thousands separators (commas) and spaces so "1,250.50" becomes "1250.50".
        $clean = str_replace([',', ' '], '', (string) $amount);

        // Accept 1-12 digits, optionally followed by a dot and 1-2 digits. $parts[1] = whole part,
        // $parts[2] = decimals (if any). Anything else is rejected.
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $clean, $parts)) {
            throw new InvalidArgumentException("Invalid money amount: {$amount}");
        }

        // Whole part x 100 plus the cents. str_pad turns ".5" into "50" cents (pads on the right).
        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /**
     * 125050 -> "1,250.50" (display only, never use the result for calculations).
     *
     * @param  int  $minor  amount in minor units (may be negative)
     * @param  string  $currency  optional currency code to put in front, e.g. "USD"
     * @return string the formatted text
     */
    public static function format(int $minor, string $currency = ''): string
    {
        // Remember the sign and work with the positive number so the cents part is never negative.
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        // Whole units with thousands separators, a dot, then cents padded to 2 digits (5 -> "05").
        $text = $sign.number_format(intdiv($minor, 100)).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);

        return $currency === '' ? $text : "{$currency} {$text}";
    }

    /**
     * Percentage in basis points (1% = 100), rounded half-up using integers only.
     *
     * @param  int  $minor  the base amount in minor units
     * @param  int  $basisPoints  the rate, e.g. 250 means 2.50%
     * @return int the percentage of the base, in minor units
     */
    public static function percentage(int $minor, int $basisPoints): int
    {
        // Multiply first, add 5000 (half of 10000) so intdiv rounds halves up instead of down.
        return intdiv($minor * $basisPoints + 5000, 10000);
    }
}
