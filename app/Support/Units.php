<?php

namespace App\Support;

/** Stock is stored in base units so 150 g comes off a KG item exactly. */
class Units
{
    /** unit => [base unit label, base units in one] */
    public const ALL = [
        'kg' => ['g', 1000],
        'g' => ['g', 1],
        'litre' => ['ml', 1000],
        'ml' => ['ml', 1],
        'piece' => ['pcs', 1],
        'bottle' => ['bottle', 1],
    ];

    public static function factor(string $unit): int
    {
        return self::ALL[$unit][1];
    }

    public static function toBase(float $quantity, string $unit): float
    {
        return round($quantity * self::factor($unit), 3);
    }

    public static function fromBase(float $quantity, string $unit): float
    {
        return round($quantity / self::factor($unit), 6);
    }

    /** Units that can be used to enter a quantity for an item kept in $unit. */
    public static function compatible(string $unit): array
    {
        return array_keys(array_filter(self::ALL, fn ($u) => $u[0] === self::ALL[$unit][0]));
    }

    public static function format(float $base, string $unit): string
    {
        $value = rtrim(rtrim(number_format(self::fromBase($base, $unit), 3), '0'), '.');
        $label = ['kg' => 'KG', 'g' => 'g', 'litre' => 'L', 'ml' => 'ml', 'piece' => 'pcs', 'bottle' => 'bottles'][$unit];

        return "$value $label";
    }
}
