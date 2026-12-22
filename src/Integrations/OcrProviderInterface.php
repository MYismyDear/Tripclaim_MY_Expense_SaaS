<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

interface OcrProviderInterface
{
    /**
     * Extracts structured receipt fields from a validated stored receipt file.
     *
     * @return array<string, mixed>
     */
    public function extractReceiptData(string $absolutePath, string $mimeType): array;
}
