<?php

declare(strict_types=1);

namespace TripClaim\Middleware;

use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\TenantContext;

/**
 * Enforces SaaS plan feature gating on tenant-scoped endpoints.
 */
final class SubscriptionMiddleware
{
    /** @var callable(): ?TenantContext */
    private $contextGetter;

    private string $requiredFeature;

    /**
     * @param callable(): ?TenantContext $contextGetter
     */
    public function __construct(callable $contextGetter, string $requiredFeature)
    {
        $this->contextGetter = $contextGetter;
        $this->requiredFeature = $requiredFeature;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $ctx = ($this->contextGetter)();
        if (!$ctx instanceof TenantContext) {
            return Response::json(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        if ($ctx->isSuperAdmin()) {
            return $next($request);
        }

        if (!$ctx->hasFeature($this->requiredFeature)) {
            return $request->expectsJson()
                ? Response::json([
                    'success' => false,
                    'error' => 'Your current subscription plan does not include the "' . $this->requiredFeature . '" feature.',
                ], 403)
                : Response::html('<h1>403 Upgrade Required</h1><p>Your subscription plan does not include this feature.</p>', 403);
        }

        return $next($request);
    }
}
