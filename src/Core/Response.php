<?php

declare(strict_types=1);

namespace TripClaim\Core;

/**
 * Standardized HTTP response wrapper supporting JSON, HTML, redirects, CSV, and authorized file streaming.
 */
final class Response
{
    private int $statusCode;

    /** @var array<string, string> */
    private array $headers = [];

    private string $body = '';
    private ?string $filePath = null;

    public function __construct(int $statusCode = 200, string $body = '', array $headers = [])
    {
        $this->statusCode = $statusCode;
        $this->body = $body;
        $this->headers = $headers;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function json(array $payload, int $statusCode = 200): self
    {
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        );
        if ($encoded === false) {
            $encoded = '{"success":false,"error":"Serialization failure"}';
            $statusCode = 500;
        }

        return new self($statusCode, $encoded, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public static function html(string $html, int $statusCode = 200): self
    {
        return new self($statusCode, $html, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public static function redirect(string $location, int $statusCode = 302): self
    {
        return new self($statusCode, '', [
            'Location' => $location,
        ]);
    }

    public static function csv(string $filename, string $csvContent): self
    {
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) ?: 'export.csv';
        return new self(200, $csvContent, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function binary(string $content, string $mimeType, string $filename, bool $inline = false): self
    {
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) ?: 'document';
        $disposition = $inline ? 'inline' : 'attachment';
        return new self(200, $content, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => $disposition . '; filename="' . $safeName . '"',
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function fileStream(string $absolutePath, string $mimeType, string $downloadName, bool $inline = false): self
    {
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $downloadName) ?: 'receipt';
        $disposition = $inline ? 'inline' : 'attachment';
        $resp = new self(200, '', [
            'Content-Type' => $mimeType,
            'Content-Disposition' => $disposition . '; filename="' . $safeName . '"',
            'Content-Length' => (string) filesize($absolutePath),
            'Cache-Control' => 'no-store, private',
        ]);
        $resp->filePath = $absolutePath;
        return $resp;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        http_response_code($this->statusCode);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        if ($this->filePath !== null && is_file($this->filePath)) {
            readfile($this->filePath);
            return;
        }

        echo $this->body;
    }
}
