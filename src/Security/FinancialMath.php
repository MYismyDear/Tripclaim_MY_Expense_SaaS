<?php

declare(strict_types=1);

namespace TripClaim\Security;

use InvalidArgumentException;

/**
 * Decimal-safe monetary arithmetic powered by bcmath (never uses float for stored values).
 */
final class FinancialMath
{
    public static function normalize(string $amount, int $scale = 2): string
    {
        $trimmed = trim($amount);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException('Invalid decimal amount: ' . $amount);
        }
        return bcadd($trimmed, '0', $scale);
    }

    public static function add(string $a, string $b, int $scale = 2): string
    {
        return bcadd(self::normalize($a, $scale + 4), self::normalize($b, $scale + 4), $scale);
    }

    public static function sub(string $a, string $b, int $scale = 2): string
    {
        return bcsub(self::normalize($a, $scale + 4), self::normalize($b, $scale + 4), $scale);
    }

    /**
     * Multiplies two decimals and rounds half-up to the target scale.
     */
    public static function mul(string $a, string $b, int $scale = 2): string
    {
        $raw = bcmul(self::normalize($a, 6), self::normalize($b, 6), $scale + 4);
        return self::roundHalfUp($raw, $scale);
    }

    public static function div(string $a, string $b, int $scale = 2): string
    {
        $divisor = self::normalize($b, 6);
        if (bccomp($divisor, '0', 6) === 0) {
            throw new InvalidArgumentException('Division by zero in financial calculation.');
        }
        $raw = bcdiv(self::normalize($a, 6), $divisor, $scale + 4);
        return self::roundHalfUp($raw, $scale);
    }

    public static function compare(string $a, string $b, int $scale = 2): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function maxZero(string $amount, int $scale = 2): string
    {
        $normalized = self::normalize($amount, $scale);
        return bccomp($normalized, '0', $scale) > 0 ? $normalized : bcadd('0', '0', $scale);
    }

    public static function roundHalfUp(string $number, int $scale = 2): string
    {
        if (!str_contains($number, '.')) {
            return bcadd($number, '0', $scale);
        }

        $negative = str_starts_with($number, '-');
        $abs = $negative ? substr($number, 1) : $number;
        $step = '0.' . str_repeat('0', $scale) . '5';
        $adjusted = bcadd($abs, $step, $scale);

        return $negative && bccomp($adjusted, '0', $scale) !== 0
            ? '-' . $adjusted
            : $adjusted;
    }
}
