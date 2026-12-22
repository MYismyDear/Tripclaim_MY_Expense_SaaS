<?php

declare(strict_types=1);

namespace TripClaim\Security;

use TripClaim\Core\Request;
use TripClaim\Core\Response;

/**
 * Applies enterprise HTTP security headers and per-request nonce-based Content-Security-Policy.
 */
final class SecurityHeaders
{
    public static function generateNonce(): string
    {
        return base64_encode(random_bytes(16));
    }

    public static function apply(Response $response, Request $request, string $nonce): Response
    {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }

        $csp = implode('; ', [
            "default-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "script-src 'self' 'nonce-" . $nonce . "'",
            "style-src 'self'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'",
        ]);

        $secured = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Content-Security-Policy', $csp);

        if ($request->isHttps()) {
            $secured = $secured->withHeader(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $secured;
    }
}
