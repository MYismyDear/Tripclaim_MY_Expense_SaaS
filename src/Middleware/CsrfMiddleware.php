<?php

declare(strict_types=1);

namespace TripClaim\Middleware;

use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\Csrf;

/**
 * Enforces CSRF token validation on all state-changing requests.
 */
final class CsrfMiddleware
{
    public function __invoke(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $submitted = $request->header('x-csrf-token');
        if ($submitted === null || $submitted === '') {
            $raw = $request->input('_csrf_token');
            $submitted = is_string($raw) ? $raw : null;
        }

        if (!Csrf::validate($submitted)) {
            return $request->expectsJson()
                ? Response::json(['success' => false, 'error' => 'Invalid or missing CSRF token.'], 403)
                : Response::html('<h1>403 Forbidden</h1><p>Invalid or missing CSRF token.</p>', 403);
        }

        return $next($request);
    }
}
