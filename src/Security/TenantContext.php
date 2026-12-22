<?php

declare(strict_types=1);

namespace TripClaim\Security;

use RuntimeException;

/**
 * Immutable authenticated user & tenant identity resolved strictly from the server session/DB.
 */
final class TenantContext
{
    private int $userId;
    private ?int $companyId;
    private ?string $companyUuid;
    private string $roleCode;
    private ?int $departmentId;
    private string $fullName;
    private string $email;

    /** @var array<int, string> */
    private array $permissions;

    /** @var array<int, string> */
    private array $subscriptionFeatures;

    /**
     * @param array<int, string> $permissions
     * @param array<int, string> $subscriptionFeatures
     */
    public function __construct(
        int $userId,
        ?int $companyId,
        ?string $companyUuid,
        string $roleCode,
        ?int $departmentId,
        string $fullName,
        string $email,
        array $permissions,
        array $subscriptionFeatures = []
    ) {
        $this->userId = $userId;
        $this->companyId = $companyId;
        $this->companyUuid = $companyUuid;
        $this->roleCode = $roleCode;
        $this->departmentId = $departmentId;
        $this->fullName = $fullName;
        $this->email = $email;
        $this->permissions = $permissions;
        $this->subscriptionFeatures = $subscriptionFeatures;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function requireCompanyId(): int
    {
        if ($this->companyId === null || $this->companyId <= 0) {
            throw new RuntimeException('Tenant company context is required for this operation.');
        }
        return $this->companyId;
    }

    public function companyUuid(): ?string
    {
        return $this->companyUuid;
    }

    public function roleCode(): string
    {
        return $this->roleCode;
    }

    public function departmentId(): ?int
    {
        return $this->departmentId;
    }

    public function fullName(): string
    {
        return $this->fullName;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleCode === 'super_admin' && $this->companyId === null;
    }

    public function hasPermission(string $permissionCode): bool
    {
        return in_array($permissionCode, $this->permissions, true);
    }

    /**
     * @return array<int, string>
     */
    public function permissions(): array
    {
        return $this->permissions;
    }

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->subscriptionFeatures, true);
    }
}
