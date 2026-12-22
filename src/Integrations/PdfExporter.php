<?php

declare(strict_types=1);

namespace TripClaim\Integrations;

/**
 * Pure-PHP minimal PDF 1.4 report generator requiring zero external libraries.
 */
final class PdfExporter
{
    /**
     * Generates a clean, paginated plain-text-table PDF document.
     *
     * @param array<int, string> $lines
     */
    public static function generateReport(string $title, array $lines): string
    {
        $allLines = array_merge([$title, str_repeat('=', min(80, strlen($title))), ''], $lines);
        $chunks = array_chunk($allLines, 48);
        if ($chunks === []) {
            $chunks = [[$title]];
        }

        $objects = [];
        $pageObjectIds = [];
        $fontId = 3;

        // Object 1: Catalog, Object 2: Pages (updated after pages are built), Object 3: Helvetica Font
        $objects[1] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[2] = ''; // placeholder
        $objects[3] = "3 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>\nendobj\n";

        $nextId = 4;
        foreach ($chunks as $pageLines) {
            $streamLines = ["BT", "/F1 9 Tf", "40 770 Td", "14 TL"];
            foreach ($pageLines as $idx => $line) {
                $escaped = self::escapePdfText(mb_substr($line, 0, 95, 'UTF-8'));
                if ($idx === 0) {
                    $streamLines[] = "(" . $escaped . ") Tj";
                } else {
                    $streamLines[] = "T* (" . $escaped . ") Tj";
                }
            }
            $streamLines[] = "ET";
            $stream = implode("\n", $streamLines);

            $contentId = $nextId++;
            $pageId = $nextId++;

            $objects[$contentId] = $contentId . " 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream\nendobj\n";
            $objects[$pageId] = $pageId . " 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 {$fontId} 0 R >> >> /Contents {$contentId} 0 R >>\nendobj\n";
            $pageObjectIds[] = $pageId . ' 0 R';
        }

        $objects[2] = "2 0 obj\n<< /Type /Pages /Kids [" . implode(' ', $pageObjectIds) . "] /Count " . count($pageObjectIds) . " >>\nendobj\n";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $obj) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $obj;
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function escapePdfText(string $text): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $clean = is_string($ascii) ? $ascii : $text;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }
}
