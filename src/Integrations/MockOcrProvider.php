<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

/**
 * Local deterministic OCR mock adapter for development and Professional-tier testing.
 */
final class MockOcrProvider implements OcrProviderInterface
{
    public function extractReceiptData(string $absolutePath, string $mimeType): array
    {
        $size = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
        return [
            'provider' => 'mock_ocr_v1',
            'merchant_name' => 'Petronas Dagangan Berhad',
            'receipt_date' => gmdate('Y-m-d'),
            'currency' => 'MYR',
            'detected_total' => '68.50',
            'supplier_tin' => 'C12345678090',
            'einvoice_detected' => true,
            'confidence' => 0.92,
            'bytes_analyzed' => $size,
            'mime_type' => $mimeType,
        ];
    }
}
