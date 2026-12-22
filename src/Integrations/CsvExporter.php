<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

/**
 * Generates RFC 4180 CSV exports with spreadsheet formula-injection neutralization.
 */
final class CsvExporter
{
    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, scalar|null>> $rows
     */
    public static function generate(array $headers, array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }

        // UTF-8 BOM for Excel compatibility in Malaysian SMEs
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_map([self::class, 'sanitizeCell'], $headers));

        foreach ($rows as $row) {
            fputcsv($fh, array_map([self::class, 'sanitizeCell'], $row));
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return is_string($csv) ? $csv : '';
    }

    private static function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }
}
