<?php

declare(strict_types=1);

namespace TripClaim\Security;

use DateTimeImmutable;

/**
 * Reusable server-side input validation and SQL identifier allowlist utilities.
 */
final class Validator
{
    public static function requiredString(mixed $value, int $minLen = 1, int $maxLen = 255): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        $len = mb_strlen($trimmed, 'UTF-8');
        if ($len < $minLen || $len > $maxLen) {
            return null;
        }

        return $trimmed;
    }

    public static function optionalString(mixed $value, int $maxLen = 1000): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        return mb_substr($trimmed, 0, $maxLen, 'UTF-8');
    }

    public static function email(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = strtolower(trim($value));
        if ($trimmed === '' || strlen($trimmed) > 191) {
            return null;
        }
        return filter_var($trimmed, FILTER_VALIDATE_EMAIL) ? $trimmed : null;
    }

    public static function strongPassword(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        if (strlen($value) < 10 || strlen($value) > 128) {
            return null;
        }
        if (!preg_match('/[A-Z]/', $value) || !preg_match('/[a-z]/', $value) || !preg_match('/[0-9]/', $value)) {
            return null;
        }
        return $value;
    }

    public static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value))) {
            return (int) trim($value);
        }
        return null;
    }

    public static function decimal(mixed $value, int $scale = 2, bool $allowZero = false): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }

        $str = trim((string) $value);
        if (!preg_match('/^\d+(\.\d{1,' . $scale . '})?$/', $str)) {
            return null;
        }

        $normalized = FinancialMath::normalize($str, $scale);
        if (!$allowZero && FinancialMath::compare($normalized, '0', $scale) <= 0) {
            return null;
        }

        return $normalized;
    }

    public static function dateYmd(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
            return null;
        }
        return $trimmed;
    }

    /**
     * @param array<int, string> $allowed
     */
    public static function inAllowlist(mixed $value, array $allowed): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        return in_array($trimmed, $allowed, true) ? $trimmed : null;
    }

    public static function currencyCode(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $upper = strtoupper(trim($value));
        return preg_match('/^[A-Z]{3}$/', $upper) ? $upper : null;
    }

    public static function safeHttpUrl(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        return filter_var($trimmed, FILTER_VALIDATE_URL) ? $trimmed : null;
    }

    /**
     * Validates dynamic SQL ORDER BY columns against a strict allowlist.
     *
     * @param array<string, string> $columnMap Map of user-supplied key => safe SQL column expression
     */
    public static function sortColumn(mixed $requested, array $columnMap, string $defaultKey): string
    {
        if (is_string($requested) && isset($columnMap[$requested])) {
            return $columnMap[$requested];
        }
        return $columnMap[$defaultKey];
    }

    public static function sortDirection(mixed $requested): string
    {
        return (is_string($requested) && strtoupper(trim($requested)) === 'ASC') ? 'ASC' : 'DESC';
    }
}
