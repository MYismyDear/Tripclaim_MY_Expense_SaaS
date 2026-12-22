<?php

declare(strict_types=1);

namespace TripClaim\Core;

/**
 * Immutable-like HTTP request abstraction with safe header, JSON, and IP parsing.
 */
final class Request
{
    private string $method;
    private string $path;

    /** @var array<string, mixed> */
    private array $query;

    /** @var array<string, mixed> */
    private array $post;

    /** @var array<string, mixed>|null */
    private ?array $jsonBody = null;

    /** @var array<string, string> */
    private array $headers;

    /** @var array<string, mixed> */
    private array $files;

    private string $ipAddress;
    private string $userAgent;
    private bool $isHttps;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<string, mixed> $files
     */
    public function __construct(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $headers = [],
        array $files = [],
        string $ipAddress = '127.0.0.1',
        string $userAgent = '',
        bool $isHttps = false,
        ?array $jsonBody = null
    ) {
        $this->method = strtoupper($method);
        $this->path = '/' . ltrim($path, '/');
        if ($this->path !== '/' && str_ends_with($this->path, '/')) {
            $this->path = rtrim($this->path, '/');
        }
        $this->query = $query;
        $this->post = $post;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->files = $files;
        $this->ipAddress = $ipAddress;
        $this->userAgent = substr($userAgent, 0, 255);
        $this->isHttps = $isHttps;
        $this->jsonBody = $jsonBody;
    }

    public static function fromGlobals(string $basePath = ''): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = (string) (parse_url($rawUri, PHP_URL_PATH) ?? '/');

        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = (string) $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headerName = strtolower(str_replace('_', '-', $key));
                $headers[$headerName] = (string) $value;
            }
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        $jsonBody = null;
        $contentType = $headers['content-type'] ?? '';
        if (str_contains(strtolower($contentType), 'application/json')) {
            $rawBody = file_get_contents('php://input');
            if (is_string($rawBody) && $rawBody !== '') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $jsonBody = $decoded;
                }
            }
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '127.0.0.1';
        }

        return new self(
            (string) $method,
            $path,
            $_GET,
            $_POST,
            $headers,
            $_FILES,
            $ip,
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            $isHttps,
            $jsonBody
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function expectsJson(): bool
    {
        if ($this->isApi()) {
            return true;
        }
        $accept = strtolower($this->header('accept') ?? '');
        return str_contains($accept, 'application/json');
    }

    public function isHttps(): bool
    {
        return $this->isHttps;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function allInput(): array
    {
        if ($this->jsonBody !== null) {
            return $this->jsonBody;
        }
        return $this->post;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $all = $this->allInput();
        return $all[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function ip(): string
    {
        return $this->ipAddress;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
    }
}
