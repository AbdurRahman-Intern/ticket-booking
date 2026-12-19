<?php

namespace App\Support;

/**
 * Human readable, hard-to-guess references such as "BKG-261207-7QK4MD".
 *
 * Used for bookings (BKG), deposits (DEP), refunds (RFD) and transactions (TXN) so staff and
 * agencies can quote them on the phone.
 */
final class Reference
{
    // No 0/O or 1/I, so references can be read out over the phone.
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * Make a random code from the safe alphabet.
     *
     * @param  int  $length  number of characters
     * @return string the random code, e.g. "7QK4MD"
     */
    public static function code(int $length = 6): string
    {
        $code = '';

        // Pick one random character per position. random_int is cryptographically secure, so
        // codes cannot be predicted (unlike rand()).
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * Build a full reference: prefix, today's date (yymmdd) and a random code.
     *
     * @param  string  $prefix  3-letter type marker such as "BKG"
     * @return string the reference, e.g. "BKG-261207-7QK4MD"
     */
    public static function make(string $prefix): string
    {
        return $prefix.'-'.date('ymd').'-'.self::code();
    }
}
