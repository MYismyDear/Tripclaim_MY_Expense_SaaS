<?php

declare(strict_types=1);

return [
    'session' => [
        'name' => $_ENV['SESSION_NAME'] ?? 'tripclaim_sid',
        'idle_timeout' => (int) ($_ENV['SESSION_IDLE_TIMEOUT'] ?? 1800),
        'absolute_timeout' => (int) ($_ENV['SESSION_ABSOLUTE_TIMEOUT'] ?? 28800),
        'cookie_secure' => filter_var($_ENV['COOKIE_SECURE'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
        'cookie_samesite' => $_ENV['COOKIE_SAMESITE'] ?? 'Lax',
    ],
    'rate_limit' => [
        'login_max_attempts' => 5,
        'login_window_seconds' => 900,
        'api_max_requests' => 120,
        'api_window_seconds' => 60,
    ],
    'uploads' => [
        'max_bytes' => 5 * 1024 * 1024, // 5 MB
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'pdf'],
        'allowed_mime_map' => [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'pdf' => ['application/pdf'],
        ],
    ],
    'cors_allowed_origins' => array_filter(
        array_map('trim', explode(',', (string) ($_ENV['CORS_ALLOWED_ORIGINS'] ?? '')))
    ),
];
