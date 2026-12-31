<?php

namespace App\Support;

/** Pakistani mobile numbers, kept as 03xxxxxxxxx however they were typed. */
class Mobile
{
    public const PATTERN = '/^03\d{9}$/';

    public static function normalize(?string $typed): string
    {
        return preg_replace('/^(0092|92|0)?(?=3\d{9}$)/', '0', preg_replace('/\D/', '', (string) $typed));
    }
}
