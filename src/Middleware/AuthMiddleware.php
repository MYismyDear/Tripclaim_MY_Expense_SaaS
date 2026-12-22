<?php

declare(strict_types=1);

namespace TripClaim\Middleware;

use PDO;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\SessionManager;
use TripClaim\Security\TenantContext;

/**
 * Verifies authenticated session, timeout bounds, user status, and hydrates TenantContext.
 */
final class AuthMiddleware
{
    private PDO $pdo;

    /** @var array<string, mixed> */
    private array $sessionConfig;

    /** @var array<string, array<string, mixed>> */
    private array $subscriptionPlans;

    /** @var callable(TenantContext): void */
    private $contextSetter;

    /**
     * @param array<string, mixed> $sessionConfig
     * @param array<string, array<string, mixed>> $subscriptionPlans
     * @param callable(TenantContext): void $contextSetter
     */
    public function __construct(
        PDO $pdo,
        array $sessionConfig,
        array $subscriptionPlans,
        callable $contextSetter
    ) {
        $this->pdo = $pdo;
        $this->sessionConfig = $sessionConfig;
        $this->subscriptionPlans = $subscriptionPlans;
        $this->contextSetter = $contextSetter;
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if (empty($_SESSION['user_id']) || SessionManager::isExpired($this->sessionConfig)) {
            SessionManager::destroy();
            return $this->unauthenticated($request);
        }

        $userId = (int) $_SESSION['user_id'];
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.company_id, u.department_id, u.full_name, u.email, u.status AS user_status,
                    u.deleted_at, r.code AS role_code, c.company_uuid, c.status AS company_status
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN companies c ON c.id = u.company_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!is_array($user) || $user['deleted_at'] !== null || $user['user_status'] !== 'active') {
            SessionManager::destroy();
            return $this->unauthenticated($request);
        }

        $companyId = $user['company_id'] !== null ? (int) $user['company_id'] : null;
        if ($companyId !== null && ($user['company_status'] ?? '') !== 'active') {
            SessionManager::destroy();
            return $request->expectsJson()
                ? Response::json(['success' => false, 'error' => 'Company account is inactive or suspended.'], 403)
                : Response::redirect('/login?error=company_suspended');
        }

        $permStmt = $this->pdo->prepare(
            'SELECT p.code
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             INNER JOIN users u ON u.role_id = rp.role_id
             WHERE u.id = :user_id'
        );
        $permStmt->execute([':user_id' => $userId]);
        $permissions = array_map('strval', $permStmt->fetchAll(PDO::FETCH_COLUMN));

        $features = [];
        if ($companyId !== null) {
            $subStmt = $this->pdo->prepare(
                'SELECT plan_code, status FROM subscriptions
                 WHERE company_id = :company_id AND status IN (\'trial\', \'active\')
                 ORDER BY id DESC LIMIT 1'
            );
            $subStmt->execute([':company_id' => $companyId]);
            $sub = $subStmt->fetch();
            if (is_array($sub)) {
                $planCode = (string) $sub['plan_code'];
                $features = $this->subscriptionPlans[$planCode]['features'] ?? [];
            }
        }

        $context = new TenantContext(
            (int) $user['id'],
            $companyId,
            $user['company_uuid'] !== null ? (string) $user['company_uuid'] : null,
            (string) $user['role_code'],
            $user['department_id'] !== null ? (int) $user['department_id'] : null,
            (string) $user['full_name'],
            (string) $user['email'],
            $permissions,
            $features
        );

        ($this->contextSetter)($context);

        return $next($request);
    }

    private function unauthenticated(Request $request): Response
    {
        return $request->expectsJson()
            ? Response::json(['success' => false, 'error' => 'Authentication required.'], 401)
            : Response::redirect('/login');
    }
}
