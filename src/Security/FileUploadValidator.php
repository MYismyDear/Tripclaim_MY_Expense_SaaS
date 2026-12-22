<?php

declare(strict_types=1);

namespace TripClaim\Security;

use finfo;
use RuntimeException;

/**
 * Hardened file upload validator checking extension allowlist, finfo MIME, magic bytes, and size.
 */
final class FileUploadValidator
{
    /** @var array<string, array<int, string>> */
    private array $allowedMimeMap;

    private int $maxBytes;

    /**
     * @param array<string, mixed> $uploadConfig
     */
    public function __construct(array $uploadConfig)
    {
        $this->maxBytes = (int) ($uploadConfig['max_bytes'] ?? 5 * 1024 * 1024);
        $this->allowedMimeMap = is_array($uploadConfig['allowed_mime_map'] ?? null)
            ? $uploadConfig['allowed_mime_map']
            : [
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png' => ['image/png'],
                'pdf' => ['application/pdf'],
            ];
    }

    /**
     * Validates an uploaded file (or staged temp file) and returns normalized metadata.
     *
     * @param array<string, mixed> $file
     * @return array{original_name: string, ext: string, mime: string, size: int, sha256: string, tmp_path: string}
     */
    public function validate(array $file, bool $requireUploadedFile = true): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed with error code ' . $error . '.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Uploaded temporary file is missing.');
        }

        if ($requireUploadedFile && !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid file upload origin.');
        }

        $size = (int) filesize($tmpPath);
        if ($size <= 0 || $size > $this->maxBytes) {
            throw new RuntimeException('File size must be between 1 byte and ' . $this->maxBytes . ' bytes.');
        }

        $originalName = basename((string) ($file['name'] ?? 'receipt'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || !isset($this->allowedMimeMap[$ext])) {
            throw new RuntimeException('File extension is not permitted.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!in_array($detectedMime, $this->allowedMimeMap[$ext], true)) {
            throw new RuntimeException('File MIME type does not match allowed type.');
        }

        if (!$this->verifyMagicBytes($tmpPath, $ext)) {
            throw new RuntimeException('File signature failed integrity check.');
        }

        $sha256 = hash_file('sha256', $tmpPath);
        if ($sha256 === false) {
            throw new RuntimeException('Unable to hash uploaded file.');
        }

        $safeOriginal = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName) ?: ('receipt.' . $ext);

        return [
            'original_name' => mb_substr($safeOriginal, 0, 250, 'UTF-8'),
            'ext' => $ext,
            'mime' => $detectedMime,
            'size' => $size,
            'sha256' => $sha256,
            'tmp_path' => $tmpPath,
        ];
    }

    /**
     * Resolves a stored receipt relative path inside the storage root safely (anti-path traversal).
     */
    public static function resolveSafePath(string $storageRoot, string $relativePath): string
    {
        $rootReal = realpath($storageRoot);
        if ($rootReal === false) {
            throw new RuntimeException('Storage root directory does not exist.');
        }

        $cleanRel = ltrim(str_replace(['..', '\\', "\0"], ['', '/', ''], $relativePath), '/');
        $fullPath = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        $resolved = realpath($fullPath);

        if ($resolved === false || !str_starts_with($resolved, $rootReal . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Invalid or unauthorized receipt path.');
        }

        return $resolved;
    }

    private function verifyMagicBytes(string $path, string $ext): bool
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return false;
        }
        $header = fread($fh, 8);
        fclose($fh);

        if ($header === false || $header === '') {
            return false;
        }

        return match ($ext) {
            'jpg', 'jpeg' => str_starts_with($header, "\xFF\xD8\xFF"),
            'png' => str_starts_with($header, "\x89PNG\r\n\x1A\n"),
            'pdf' => str_starts_with($header, '%PDF-'),
            default => false,
        };
    }
}
