<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

interface CurrencyProviderInterface
{
    /**
     * Returns exchange rate converting 1 unit of $currencyCode to MYR as a decimal string (scale 6).
     */
    public function getRateToMyr(string $currencyCode, string $dateYmd): string;
}
