<?php

namespace App\Support;

/** Pakistani mobile numbers, kept as 03xxxxxxxxx however they were typed. */
class Mobile
{
    public const PATTERN = '/^03\d{9}$/';

    public static function normalize(mixed $typed): string
    {
        // Anything that is not text, such as a list, is simply not a number.
        $typed = is_scalar($typed) ? (string) $typed : '';

        return preg_replace('/^(0092|92|0)?(?=3\d{9}$)/', '0', preg_replace('/\D/', '', $typed));
    }
}
