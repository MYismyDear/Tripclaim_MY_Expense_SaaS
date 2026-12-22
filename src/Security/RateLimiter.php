<?php

declare(strict_types=1);

namespace TripClaim\Security;

use PDO;

/**
 * Sliding-window login brute-force rate limiter backed by login_attempts.
 */
final class RateLimiter
{
    private PDO $pdo;
    private int $maxAttempts;
    private int $windowSeconds;

    public function __construct(PDO $pdo, int $maxAttempts = 5, int $windowSeconds = 900)
    {
        $this->pdo = $pdo;
        $this->maxAttempts = $maxAttempts;
        $this->windowSeconds = $windowSeconds;
    }

    public function isLoginBlocked(string $email, string $ipAddress): bool
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $this->windowSeconds);

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0 AND attempted_at >= :cutoff AND (email = :email OR ip_address = :ip)'
        );
        $stmt->execute([
            ':cutoff' => $cutoff,
            ':email' => strtolower(trim($email)),
            ':ip' => $ipAddress,
        ]);

        return ((int) $stmt->fetchColumn()) >= $this->maxAttempts;
    }

    public function recordLoginAttempt(string $email, string $ipAddress, bool $success): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO login_attempts (email, ip_address, attempted_at, success)
             VALUES (:email, :ip, :attempted_at, :success)'
        );
        $stmt->execute([
            ':email' => strtolower(trim($email)),
            ':ip' => $ipAddress,
            ':attempted_at' => gmdate('Y-m-d H:i:s'),
            ':success' => $success ? 1 : 0,
        ]);
    }
}
