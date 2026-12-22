<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

use PDO;

/**
 * Shared base repository enforcing parameterized tenant-scoped queries.
 */
abstract class BaseTenantRepository
{
    protected PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    protected function forUpdateClause(): string
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return $driver === 'sqlite' ? '' : ' FOR UPDATE';
    }

    protected function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * @return array{limit: int, offset: int, page: int, per_page: int}
     */
    protected function pagination(int $page, int $perPage): array
    {
        $safePage = max(1, $page);
        $safePerPage = min(100, max(1, $perPage));
        return [
            'limit' => $safePerPage,
            'offset' => ($safePage - 1) * $safePerPage,
            'page' => $safePage,
            'per_page' => $safePerPage,
        ];
    }
}
