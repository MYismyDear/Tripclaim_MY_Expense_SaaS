<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

use PDO;
use RuntimeException;

/**
 * Resolves FX rates from currency_rates table (with latest available rate fallback).
 */
final class CachedCurrencyProvider implements CurrencyProviderInterface
{
    private PDO $pdo;

    /** @var array<string, string> */
    private const STATIC_FALLBACKS = [
        'MYR' => '1.000000',
        'SGD' => '3.320000',
        'USD' => '4.450000',
        'THB' => '0.129000',
        'JPY' => '0.029500',
        'IDR' => '0.000280',
        'GBP' => '5.650000',
        'EUR' => '4.780000',
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getRateToMyr(string $currencyCode, string $dateYmd): string
    {
        $code = strtoupper(trim($currencyCode));
        if ($code === 'MYR') {
            return '1.000000';
        }

        $stmt = $this->pdo->prepare(
            'SELECT rate_to_myr FROM currency_rates
             WHERE base_currency = :base AND target_currency = \'MYR\' AND rate_date <= :rate_date
             ORDER BY rate_date DESC LIMIT 1'
        );
        $stmt->execute([':base' => $code, ':rate_date' => $dateYmd]);
        $rate = $stmt->fetchColumn();

        if ($rate !== false && $rate !== null) {
            return (string) $rate;
        }

        if (isset(self::STATIC_FALLBACKS[$code])) {
            return self::STATIC_FALLBACKS[$code];
        }

        throw new RuntimeException('Exchange rate not available for currency: ' . $code);
    }
}
