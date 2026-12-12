<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public const int SCALE = 2;

    /**
     * Normalize a numeric string or float/int to a fixed 2-decimal numeric string.
     *
     * @return numeric-string
     */
    public static function normalize(string|int|float $amount): string
    {
        $raw = trim((string) $amount);

        if (! is_numeric($raw) || preg_match('/^-?\d+(\.\d+)?$/', $raw) !== 1) {
            throw new InvalidArgumentException("Invalid monetary amount [{$raw}].");
        }

        return bcadd($raw, '0.00', self::SCALE);
    }

    /**
     * @return numeric-string
     */
    public static function add(string|int|float $left, string|int|float $right): string
    {
        return bcadd(self::normalize($left), self::normalize($right), self::SCALE);
    }

    /**
     * @return numeric-string
     */
    public static function sub(string|int|float $left, string|int|float $right): string
    {
        return bcsub(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function compare(string|int|float $left, string|int|float $right): int
    {
        return bccomp(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function isPositive(string|int|float $amount): bool
    {
        return self::compare($amount, '0.00') > 0;
    }

    public static function percentage(string|int|float $part, string|int|float $whole): float
    {
        $normalizedWhole = self::normalize($whole);

        if (bccomp($normalizedWhole, '0.00', self::SCALE) <= 0) {
            return 0.0;
        }

        $ratio = bcdiv(bcmul(self::normalize($part), '100', 4), $normalizedWhole, 2);

        return (float) $ratio;
    }
}
