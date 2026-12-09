<?php

namespace App\Support;

/** Human readable, hard-to-guess references such as "BKG-261207-7QK4MD". */
final class Reference
{
    // No 0/O or 1/I, so references can be read out over the phone.
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function code(int $length = 6): string
    {
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    public static function make(string $prefix): string
    {
        return $prefix.'-'.date('ymd').'-'.self::code();
    }
}
