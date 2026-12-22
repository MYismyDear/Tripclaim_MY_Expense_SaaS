<?php

declare(strict_types=1);

namespace TripClaim\Middleware;

use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\TenantContext;

/**
 * Server-side RBAC enforcement checking role or permission allowlists.
 */
final class RbacMiddleware
{
    /** @var callable(): ?TenantContext */
    private $contextGetter;

    /** @var array<int, string> */
    private array $requiredPermissions;

    /** @var array<int, string> */
    private array $allowedRoles;

    /**
     * @param callable(): ?TenantContext $contextGetter
     * @param array<int, string> $requiredPermissions Any matching permission grants access (OR) unless empty
     * @param array<int, string> $allowedRoles Any matching role grants access if permissions empty
     */
    public function __construct(
        callable $contextGetter,
        array $requiredPermissions = [],
        array $allowedRoles = []
    ) {
        $this->contextGetter = $contextGetter;
        $this->requiredPermissions = $requiredPermissions;
        $this->allowedRoles = $allowedRoles;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $ctx = ($this->contextGetter)();
        if (!$ctx instanceof TenantContext) {
            return Response::json(['success' => false, 'error' => 'Unauthorized.'], 401);
        }

        if ($this->allowedRoles !== [] && !in_array($ctx->roleCode(), $this->allowedRoles, true)) {
            return $this->forbidden($request);
        }

        if ($this->requiredPermissions !== []) {
            $authorized = false;
            foreach ($this->requiredPermissions as $permission) {
                if ($ctx->hasPermission($permission)) {
                    $authorized = true;
                    break;
                }
            }
            if (!$authorized) {
                return $this->forbidden($request);
            }
        }

        return $next($request);
    }

    private function forbidden(Request $request): Response
    {
        return $request->expectsJson()
            ? Response::json(['success' => false, 'error' => 'Forbidden: insufficient permissions.'], 403)
            : Response::html('<h1>403 Forbidden</h1><p>You do not have permission to access this resource.</p>', 403);
    }
}
