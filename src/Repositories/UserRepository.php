<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

use PDO;

final class UserRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.*, r.code AS role_code, r.name AS role_name, c.status AS company_status, c.company_uuid
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN companies c ON c.id = u.company_id
             WHERE u.email = :email AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':email' => strtolower(trim($email))]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findInCompany(int $companyId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.company_id, u.role_id, u.department_id, u.manager_user_id,
                    u.employee_code, u.full_name, u.email, u.phone, u.status,
                    u.email_verified_at, u.last_login_at, r.code AS role_code, r.name AS role_name,
                    d.name AS department_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id AND d.company_id = u.company_id
             WHERE u.company_id = :company_id AND u.id = :user_id AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':user_id' => $userId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByCompany(int $companyId, ?string $search = null): array
    {
        $sql = 'SELECT u.id, u.employee_code, u.full_name, u.email, u.phone, u.status,
                       u.department_id, u.manager_user_id, r.code AS role_code, r.name AS role_name,
                       d.name AS department_name
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                LEFT JOIN departments d ON d.id = u.department_id AND d.company_id = u.company_id
                WHERE u.company_id = :company_id AND u.deleted_at IS NULL';
        $params = [':company_id' => $companyId];

        if ($search !== null && $search !== '') {
            $sql .= ' AND (u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.employee_code LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql .= ' ORDER BY u.full_name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countActiveSeats(int $companyId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM users
             WHERE company_id = :company_id AND deleted_at IS NULL AND status IN ('invited', 'active')"
        );
        $stmt->execute([':company_id' => $companyId]);
        return (int) $stmt->fetchColumn();
    }

    public function findRoleIdByCode(string $roleCode): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM roles WHERE code = :code LIMIT 1');
        $stmt->execute([':code' => $roleCode]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (
                company_id, role_id, department_id, manager_user_id, employee_code,
                full_name, email, password_hash, phone, email_verified_at, status,
                created_at, updated_at
             ) VALUES (
                :company_id, :role_id, :department_id, :manager_user_id, :employee_code,
                :full_name, :email, :password_hash, :phone, :email_verified_at, :status,
                :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $data['company_id'],
            ':role_id' => $data['role_id'],
            ':department_id' => $data['department_id'] ?? null,
            ':manager_user_id' => $data['manager_user_id'] ?? null,
            ':employee_code' => $data['employee_code'] ?? null,
            ':full_name' => $data['full_name'],
            ':email' => strtolower(trim((string) $data['email'])),
            ':password_hash' => $data['password_hash'],
            ':phone' => $data['phone'] ?? null,
            ':email_verified_at' => $data['email_verified_at'] ?? null,
            ':status' => $data['status'] ?? 'invited',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET password_hash = :hash, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':hash' => $passwordHash,
            ':updated_at' => $this->nowUtc(),
            ':id' => $userId,
        ]);
    }

    public function updateLastLogin(int $userId): void
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = :last_login_at, updated_at = :updated_at WHERE id = :id');
        $stmt->execute([':last_login_at' => $now, ':updated_at' => $now, ':id' => $userId]);
    }

    public function storeAuthToken(int $userId, string $type, string $tokenHash, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO auth_tokens (user_id, token_type, token_hash, expires_at, created_at)
             VALUES (:user_id, :token_type, :token_hash, :expires_at, :created_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':token_type' => $type,
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
            ':created_at' => $this->nowUtc(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findValidAuthToken(string $type, string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM auth_tokens
             WHERE token_type = :type AND token_hash = :hash AND used_at IS NULL AND expires_at >= :now
             LIMIT 1'
        );
        $stmt->execute([
            ':type' => $type,
            ':hash' => $tokenHash,
            ':now' => $this->nowUtc(),
        ]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function markAuthTokenUsed(int $tokenId): void
    {
        $stmt = $this->pdo->prepare('UPDATE auth_tokens SET used_at = :now WHERE id = :id');
        $stmt->execute([':now' => $this->nowUtc(), ':id' => $tokenId]);
    }

    public function activateVerifiedUser(int $userId): void
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "UPDATE users SET email_verified_at = :verified_at, status = 'active', updated_at = :updated_at WHERE id = :id"
        );
        $stmt->execute([':verified_at' => $now, ':updated_at' => $now, ':id' => $userId]);
    }

    public function updateMemberInCompany(int $companyId, int $userId, int $roleId, ?int $departmentId, ?int $managerId, string $status): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET role_id = :role_id, department_id = :dept_id, manager_user_id = :mgr_id,
                 status = :status, updated_at = :updated_at
             WHERE company_id = :company_id AND id = :user_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':role_id' => $roleId,
            ':dept_id' => $departmentId,
            ':mgr_id' => $managerId,
            ':status' => $status,
            ':updated_at' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':user_id' => $userId,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function findAlternateCompanyAdmin(int $companyId, int $excludeUserId): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.company_id = :company_id AND u.id <> :exclude_id
               AND u.status = 'active' AND u.deleted_at IS NULL
               AND r.code IN ('company_admin', 'manager')
             ORDER BY CASE WHEN r.code = 'company_admin' THEN 0 ELSE 1 END, u.id ASC
             LIMIT 1"
        );
        $stmt->execute([':company_id' => $companyId, ':exclude_id' => $excludeUserId]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }
}
