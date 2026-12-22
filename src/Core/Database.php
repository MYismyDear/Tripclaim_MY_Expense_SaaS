<?php

declare(strict_types=1);

namespace TripClaim\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Centralized PDO connection manager enforcing strict prepared statements and UTC session timezone.
 */
final class Database
{
    private static ?PDO $instance = null;

    /**
     * @param array<string, mixed> $config
     */
    public static function connect(array $config): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 3306);
        $database = (string) ($config['database'] ?? '');
        $charset = (string) ($config['charset'] ?? 'utf8mb4');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $options = is_array($config['options'] ?? null) ? $config['options'] : [];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $host,
            $port,
            $database,
            $charset
        );

        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            $pdo->exec("SET time_zone = '+00:00'");
            self::$instance = $pdo;
            return self::$instance;
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed.', 0, $e);
        }
    }

    public static function connection(): PDO
    {
        if (!self::$instance instanceof PDO) {
            throw new RuntimeException('Database connection has not been initialized.');
        }

        return self::$instance;
    }

    /**
     * Execute a callback within an atomic database transaction.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $startedTransaction = !$pdo->inTransaction();

        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($pdo);
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
