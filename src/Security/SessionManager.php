<?php

declare(strict_types=1);

namespace TripClaim\Security;

use TripClaim\Core\Request;

/**
 * Hardened PHP session lifecycle manager with idle/absolute expiration and ID regeneration.
 */
final class SessionManager
{
    /**
     * @param array<string, mixed> $sessionConfig
     */
    public static function start(array $sessionConfig, Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = (bool) ($sessionConfig['cookie_secure'] ?? false) || $request->isHttps();
        $samesite = (string) ($sessionConfig['cookie_samesite'] ?? 'Lax');
        $name = (string) ($sessionConfig['name'] ?? 'tripclaim_sid');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_name($name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $samesite,
        ]);

        session_start();
    }

    /**
     * @param array<string, mixed> $sessionConfig
     */
    public static function isExpired(array $sessionConfig): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }

        $now = time();
        $idleTimeout = (int) ($sessionConfig['idle_timeout'] ?? 1800);
        $absoluteTimeout = (int) ($sessionConfig['absolute_timeout'] ?? 28800);

        $lastActivity = (int) ($_SESSION['last_activity_at'] ?? $now);
        $createdAt = (int) ($_SESSION['session_created_at'] ?? $now);

        if (($now - $lastActivity) > $idleTimeout || ($now - $createdAt) > $absoluteTimeout) {
            return true;
        }

        $_SESSION['last_activity_at'] = $now;
        return false;
    }

    public static function establishAuthenticatedSession(int $userId, ?int $companyId, string $roleCode): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $now = time();
        $_SESSION['user_id'] = $userId;
        $_SESSION['company_id'] = $companyId;
        $_SESSION['role_code'] = $roleCode;
        $_SESSION['session_created_at'] = $now;
        $_SESSION['last_activity_at'] = $now;
        Csrf::regenerate();
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool) ($params['secure'] ?? false),
                    'httponly' => true,
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }
        session_destroy();
    }
}
