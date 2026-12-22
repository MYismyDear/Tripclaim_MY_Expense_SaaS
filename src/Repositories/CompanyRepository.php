<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class CompanyRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $companyId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM companies WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $companyId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO companies (
                company_uuid, name, ssm_reg_no, tin_no, sst_no, email, phone,
                address, state, postcode, default_currency, timezone, status, created_at, updated_at
             ) VALUES (
                :uuid, :name, :ssm_reg_no, :tin_no, :sst_no, :email, :phone,
                :address, :state, :postcode, :default_currency, :timezone, :status, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':uuid' => $data['company_uuid'],
            ':name' => $data['name'],
            ':ssm_reg_no' => $data['ssm_reg_no'],
            ':tin_no' => $data['tin_no'] ?? null,
            ':sst_no' => $data['sst_no'] ?? null,
            ':email' => $data['email'],
            ':phone' => $data['phone'] ?? null,
            ':address' => $data['address'] ?? null,
            ':state' => $data['state'] ?? null,
            ':postcode' => $data['postcode'] ?? null,
            ':default_currency' => $data['default_currency'] ?? 'MYR',
            ':timezone' => $data['timezone'] ?? 'Asia/Kuala_Lumpur',
            ':status' => $data['status'] ?? 'active',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateProfile(int $companyId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE companies
             SET name = :name, ssm_reg_no = :ssm_reg_no, tin_no = :tin_no, sst_no = :sst_no,
                 email = :email, phone = :phone, address = :address, state = :state,
                 postcode = :postcode, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':ssm_reg_no' => $data['ssm_reg_no'],
            ':tin_no' => $data['tin_no'],
            ':sst_no' => $data['sst_no'],
            ':email' => $data['email'],
            ':phone' => $data['phone'],
            ':address' => $data['address'],
            ':state' => $data['state'],
            ':postcode' => $data['postcode'],
            ':updated_at' => $this->nowUtc(),
            ':id' => $companyId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDepartments(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.*, u.full_name AS manager_name
             FROM departments d
             LEFT JOIN users u ON u.id = d.manager_user_id AND u.company_id = d.company_id
             WHERE d.company_id = :company_id AND d.deleted_at IS NULL
             ORDER BY d.name ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    public function createDepartment(int $companyId, string $code, string $name, ?int $managerUserId = null): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO departments (company_id, code, name, manager_user_id, is_active, created_at, updated_at)
             VALUES (:company_id, :code, :name, :manager_user_id, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':code' => strtoupper(trim($code)),
            ':name' => $name,
            ':manager_user_id' => $managerUserId,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listProjects(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, d.name AS department_name
             FROM projects p
             LEFT JOIN departments d ON d.id = p.department_id AND d.company_id = p.company_id
             WHERE p.company_id = :company_id AND p.deleted_at IS NULL
             ORDER BY p.name ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    public function createProject(int $companyId, string $code, string $name, ?int $departmentId = null, ?string $clientName = null): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO projects (company_id, department_id, code, name, client_name, status, created_at, updated_at)
             VALUES (:company_id, :dept_id, :code, :name, :client_name, 'active', :created_at, :updated_at)"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':dept_id' => $departmentId,
            ':code' => strtoupper(trim($code)),
            ':name' => $name,
            ':client_name' => $clientName,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listExpensePolicies(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM expense_policies WHERE company_id = :company_id ORDER BY category ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPolicyByCategory(int $companyId, string $category): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM expense_policies WHERE company_id = :company_id AND category = :category AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':category' => $category]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function upsertExpensePolicy(
        int $companyId,
        string $category,
        ?string $dailyLimit,
        ?string $perItemLimit,
        string $receiptAbove,
        int $maxAgeDays
    ): void {
        $existing = $this->pdo->prepare(
            'SELECT id FROM expense_policies WHERE company_id = :company_id AND category = :category LIMIT 1'
        );
        $existing->execute([':company_id' => $companyId, ':category' => $category]);
        $id = $existing->fetchColumn();
        $now = $this->nowUtc();

        if ($id !== false) {
            $stmt = $this->pdo->prepare(
                'UPDATE expense_policies
                 SET daily_limit_myr = :daily, per_item_limit_myr = :item,
                     receipt_required_above_myr = :receipt_above, max_claim_age_days = :age,
                     is_active = 1, updated_at = :now
                 WHERE id = :id AND company_id = :company_id'
            );
            $stmt->execute([
                ':daily' => $dailyLimit,
                ':item' => $perItemLimit,
                ':receipt_above' => $receiptAbove,
                ':age' => $maxAgeDays,
                ':now' => $now,
                ':id' => (int) $id,
                ':company_id' => $companyId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO expense_policies (
                company_id, category, daily_limit_myr, per_item_limit_myr,
                receipt_required_above_myr, max_claim_age_days, allow_without_trip,
                requires_finance_verification, is_active, created_at, updated_at
             ) VALUES (
                :company_id, :category, :daily, :item, :receipt_above, :age, 1, 1, 1, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':category' => $category,
            ':daily' => $dailyLimit,
            ':item' => $perItemLimit,
            ':receipt_above' => $receiptAbove,
            ':age' => $maxAgeDays,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listMileageRates(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM mileage_rates WHERE company_id = :company_id AND is_active = 1 ORDER BY vehicle_type ASC'
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveMileageRate(int $companyId, string $vehicleType, string $onDateYmd): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM mileage_rates
             WHERE company_id = :company_id AND vehicle_type = :vtype AND is_active = 1
               AND effective_from <= :on_date_from AND (effective_to IS NULL OR effective_to >= :on_date_to)
             ORDER BY effective_from DESC LIMIT 1'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':vtype' => $vehicleType,
            ':on_date_from' => $onDateYmd,
            ':on_date_to' => $onDateYmd,
        ]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function createMileageRate(int $companyId, string $vehicleType, string $ratePerKm, string $effectiveFrom): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO mileage_rates (company_id, vehicle_type, rate_per_km_myr, effective_from, is_active, created_at, updated_at)
             VALUES (:company_id, :vtype, :rate, :eff_from, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':vtype' => $vehicleType,
            ':rate' => $ratePerKm,
            ':eff_from' => $effectiveFrom,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCurrentSubscription(int $companyId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM subscriptions WHERE company_id = :company_id ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createSubscription(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO subscriptions (
                company_id, plan_code, plan_name, monthly_price_myr, max_employees,
                status, trial_ends_at, current_period_start, current_period_end,
                last_payment_ref, last_payment_date, billing_notes, created_at, updated_at
             ) VALUES (
                :company_id, :plan_code, :plan_name, :price, :max_emp,
                :status, :trial_ends, :p_start, :p_end,
                :pay_ref, :pay_date, :notes, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':plan_code' => $data['plan_code'],
            ':plan_name' => $data['plan_name'],
            ':price' => $data['monthly_price_myr'],
            ':max_emp' => $data['max_employees'],
            ':status' => $data['status'],
            ':trial_ends' => $data['trial_ends_at'] ?? null,
            ':p_start' => $data['current_period_start'],
            ':p_end' => $data['current_period_end'],
            ':pay_ref' => $data['last_payment_ref'] ?? null,
            ':pay_date' => $data['last_payment_date'] ?? null,
            ':notes' => $data['billing_notes'] ?? null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function hasActiveDelegation(int $companyId, int $delegatorId, int $delegateId, string $scope): bool
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM approval_delegations
             WHERE company_id = :company_id
               AND delegator_user_id = :delegator_id
               AND delegate_user_id = :delegate_id
               AND is_active = 1
               AND starts_at <= :starts_now AND ends_at >= :ends_now
               AND scope IN ('all', :scope)"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':delegator_id' => $delegatorId,
            ':delegate_id' => $delegateId,
            ':starts_now' => $now,
            ':ends_now' => $now,
            ':scope' => $scope,
        ]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    public function createDelegation(int $companyId, int $delegatorId, int $delegateId, string $scope, string $startsAt, string $endsAt, int $createdBy): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO approval_delegations (
                company_id, delegator_user_id, delegate_user_id, scope, starts_at, ends_at,
                is_active, created_by, created_at, updated_at
             ) VALUES (
                :company_id, :delegator, :delegate, :scope, :starts, :ends, 1, :created_by, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':delegator' => $delegatorId,
            ':delegate' => $delegateId,
            ':scope' => $scope,
            ':starts' => $startsAt,
            ':ends' => $endsAt,
            ':created_by' => $createdBy,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAllCompaniesForPlatform(): array
    {
        $stmt = $this->pdo->query(
            'SELECT c.*, s.plan_code, s.plan_name, s.status AS subscription_status, s.max_employees,
                    (SELECT COUNT(*) FROM users u WHERE u.company_id = c.id AND u.deleted_at IS NULL) AS user_count
             FROM companies c
             LEFT JOIN subscriptions s ON s.id = (
                 SELECT s2.id FROM subscriptions s2 WHERE s2.company_id = c.id ORDER BY s2.id DESC LIMIT 1
             )
             ORDER BY c.created_at DESC'
        );
        return $stmt->fetchAll();
    }

    public function updateCompanyStatus(int $companyId, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE companies SET status = :status, updated_at = :now WHERE id = :id');
        $stmt->execute([':status' => $status, ':now' => $this->nowUtc(), ':id' => $companyId]);
        return $stmt->rowCount() > 0;
    }
}
