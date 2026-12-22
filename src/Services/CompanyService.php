<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Integrations\MailerInterface;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\UserRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\PasswordHasher;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class CompanyService
{
    private CompanyRepository $companies;
    private UserRepository $users;
    private AuditLogger $audit;
    private MailerInterface $mailer;

    /** @var array<string, array<string, mixed>> */
    private array $plans;

    private string $appUrl;

    /**
     * @param array<string, array<string, mixed>> $plans
     */
    public function __construct(
        CompanyRepository $companies,
        UserRepository $users,
        AuditLogger $audit,
        MailerInterface $mailer,
        array $plans,
        string $appUrl
    ) {
        $this->companies = $companies;
        $this->users = $users;
        $this->audit = $audit;
        $this->mailer = $mailer;
        $this->plans = $plans;
        $this->appUrl = rtrim($appUrl, '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverview(TenantContext $ctx): array
    {
        $companyId = $ctx->requireCompanyId();
        return [
            'company' => $this->companies->findById($companyId),
            'subscription' => $this->companies->getCurrentSubscription($companyId),
            'departments' => $this->companies->listDepartments($companyId),
            'projects' => $this->companies->listProjects($companyId),
            'users' => $this->users->listByCompany($companyId),
            'policies' => $this->companies->listExpensePolicies($companyId),
            'mileage_rates' => $this->companies->listMileageRates($companyId),
            'plans' => $this->plans,
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateProfile(TenantContext $ctx, array $input, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $name = Validator::requiredString($input['name'] ?? null, 2, 180);
        $ssm = Validator::requiredString($input['ssm_reg_no'] ?? null, 4, 50);
        $email = Validator::email($input['email'] ?? null);

        if ($name === null || $ssm === null || $email === null) {
            throw new RuntimeException('Valid company name, SSM registration number, and email are required.');
        }

        $old = $this->companies->findById($companyId);
        $this->companies->updateProfile($companyId, [
            'name' => $name,
            'ssm_reg_no' => $ssm,
            'tin_no' => Validator::optionalString($input['tin_no'] ?? null, 50),
            'sst_no' => Validator::optionalString($input['sst_no'] ?? null, 50),
            'email' => $email,
            'phone' => Validator::optionalString($input['phone'] ?? null, 30),
            'address' => Validator::optionalString($input['address'] ?? null, 255),
            'state' => Validator::optionalString($input['state'] ?? null, 80),
            'postcode' => Validator::optionalString($input['postcode'] ?? null, 15),
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'company.profile_updated', 'company', $companyId, $old, [
            'name' => $name,
            'ssm_reg_no' => $ssm,
        ], $ip, $ua);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createDepartment(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $code = Validator::requiredString($input['code'] ?? null, 2, 30);
        $name = Validator::requiredString($input['name'] ?? null, 2, 120);
        $managerId = Validator::positiveInt($input['manager_user_id'] ?? null);

        if ($code === null || $name === null) {
            throw new RuntimeException('Department code and name are required.');
        }

        if ($managerId !== null && $this->users->findInCompany($companyId, $managerId) === null) {
            throw new RuntimeException('Selected department manager does not belong to your company.');
        }

        $id = $this->companies->createDepartment($companyId, $code, $name, $managerId);
        $this->audit->log($companyId, $ctx->userId(), 'department.created', 'department', $id, null, [
            'code' => $code,
            'name' => $name,
        ], $ip, $ua);
        return $id;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createProject(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $code = Validator::requiredString($input['code'] ?? null, 2, 40);
        $name = Validator::requiredString($input['name'] ?? null, 2, 150);
        $departmentId = Validator::positiveInt($input['department_id'] ?? null);
        $clientName = Validator::optionalString($input['client_name'] ?? null, 150);

        if ($code === null || $name === null) {
            throw new RuntimeException('Project code and name are required.');
        }

        $id = $this->companies->createProject($companyId, $code, $name, $departmentId, $clientName);
        $this->audit->log($companyId, $ctx->userId(), 'project.created', 'project', $id, null, [
            'code' => $code,
            'name' => $name,
        ], $ip, $ua);
        return $id;
    }

    /**
     * Invites an employee within subscription seat limits.
     *
     * @param array<string, mixed> $input
     * @return array{user_id: int, invite_token: string}
     */
    public function inviteEmployee(TenantContext $ctx, array $input, string $ip, string $ua): array
    {
        $companyId = $ctx->requireCompanyId();
        $fullName = Validator::requiredString($input['full_name'] ?? null, 2, 150);
        $email = Validator::email($input['email'] ?? null);
        $roleCode = Validator::inAllowlist($input['role_code'] ?? null, ['company_admin', 'manager', 'finance', 'employee']);
        $departmentId = Validator::positiveInt($input['department_id'] ?? null);
        $managerId = Validator::positiveInt($input['manager_user_id'] ?? null);
        $employeeCode = Validator::optionalString($input['employee_code'] ?? null, 40);

        if ($fullName === null || $email === null || $roleCode === null) {
            throw new RuntimeException('Valid full name, email, and role are required.');
        }

        if ($this->users->findByEmail($email) !== null) {
            throw new RuntimeException('An account with this email already exists.');
        }

        $sub = $this->companies->getCurrentSubscription($companyId);
        $maxSeats = (int) ($sub['max_employees'] ?? 10);
        if ($this->users->countActiveSeats($companyId) >= $maxSeats) {
            throw new RuntimeException('Employee seat limit reached (' . $maxSeats . '). Please upgrade your subscription plan.');
        }

        $roleId = $this->users->findRoleIdByCode($roleCode);
        if ($roleId === null) {
            throw new RuntimeException('Invalid role specified.');
        }

        if ($managerId !== null && $this->users->findInCompany($companyId, $managerId) === null) {
            throw new RuntimeException('Manager user does not belong to your company.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $tempPassHash = PasswordHasher::hash(bin2hex(random_bytes(24)));

        $userId = Database::transaction(function () use (
            $companyId,
            $roleId,
            $departmentId,
            $managerId,
            $employeeCode,
            $fullName,
            $email,
            $tempPassHash,
            $tokenHash,
            $roleCode,
            $ctx,
            $ip,
            $ua
        ): int {
            $id = $this->users->create([
                'company_id' => $companyId,
                'role_id' => $roleId,
                'department_id' => $departmentId,
                'manager_user_id' => $managerId,
                'employee_code' => $employeeCode,
                'full_name' => $fullName,
                'email' => $email,
                'password_hash' => $tempPassHash,
                'status' => 'invited',
            ]);

            $this->users->storeAuthToken($id, 'employee_invite', $tokenHash, gmdate('Y-m-d H:i:s', time() + 7 * 86400));

            $this->audit->log($companyId, $ctx->userId(), 'user.invited', 'user', $id, null, [
                'email' => $email,
                'role_code' => $roleCode,
            ], $ip, $ua);

            return $id;
        });

        $inviteUrl = $this->appUrl . '/accept-invite?token=' . $rawToken;
        $this->mailer->send(
            $email,
            'You are invited to TripClaim MY',
            "Hello {$fullName},\nYou have been invited to join TripClaim MY as {$roleCode}.\nActivate your account: {$inviteUrl}"
        );

        return ['user_id' => $userId, 'invite_token' => $rawToken];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateEmployee(TenantContext $ctx, int $targetUserId, array $input, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $existing = $this->users->findInCompany($companyId, $targetUserId);
        if ($existing === null) {
            throw new RuntimeException('Employee not found.');
        }

        $roleCode = Validator::inAllowlist($input['role_code'] ?? null, ['company_admin', 'manager', 'finance', 'employee']);
        $status = Validator::inAllowlist($input['status'] ?? null, ['invited', 'active', 'suspended', 'locked']);
        $departmentId = Validator::positiveInt($input['department_id'] ?? null);
        $managerId = Validator::positiveInt($input['manager_user_id'] ?? null);

        if ($roleCode === null || $status === null) {
            throw new RuntimeException('Valid role and status are required.');
        }

        if ($targetUserId === $ctx->userId() && $status !== 'active') {
            throw new RuntimeException('You cannot suspend your own account.');
        }

        $roleId = $this->users->findRoleIdByCode($roleCode);
        if ($roleId === null) {
            throw new RuntimeException('Invalid role.');
        }

        $this->users->updateMemberInCompany($companyId, $targetUserId, $roleId, $departmentId, $managerId, $status);

        $this->audit->log($companyId, $ctx->userId(), 'user.role_or_status_changed', 'user', $targetUserId, [
            'role_code' => $existing['role_code'],
            'status' => $existing['status'],
        ], [
            'role_code' => $roleCode,
            'status' => $status,
        ], $ip, $ua);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function savePolicy(TenantContext $ctx, array $input, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $category = Validator::requiredString($input['category'] ?? null, 2, 60);
        if ($category === null) {
            throw new RuntimeException('Category is required.');
        }

        $daily = isset($input['daily_limit_myr']) && $input['daily_limit_myr'] !== ''
            ? Validator::decimal($input['daily_limit_myr'], 2, true)
            : null;
        $perItem = isset($input['per_item_limit_myr']) && $input['per_item_limit_myr'] !== ''
            ? Validator::decimal($input['per_item_limit_myr'], 2, true)
            : null;
        $receiptAbove = Validator::decimal($input['receipt_required_above_myr'] ?? '0.00', 2, true) ?? '0.00';
        $maxAge = Validator::positiveInt($input['max_claim_age_days'] ?? 60) ?? 60;

        $this->companies->upsertExpensePolicy($companyId, $category, $daily, $perItem, $receiptAbove, $maxAge);
        $this->audit->log($companyId, $ctx->userId(), 'policy.updated', 'expense_policy', null, null, [
            'category' => $category,
            'daily_limit_myr' => $daily,
            'per_item_limit_myr' => $perItem,
        ], $ip, $ua);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function addMileageRate(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $vehicleType = Validator::requiredString($input['vehicle_type'] ?? null, 2, 50);
        $rate = Validator::decimal($input['rate_per_km_myr'] ?? null, 4);
        $effectiveFrom = Validator::dateYmd($input['effective_from'] ?? gmdate('Y-m-d')) ?? gmdate('Y-m-d');

        if ($vehicleType === null || $rate === null) {
            throw new RuntimeException('Vehicle type and positive mileage rate are required.');
        }

        $id = $this->companies->createMileageRate($companyId, $vehicleType, $rate, $effectiveFrom);
        $this->audit->log($companyId, $ctx->userId(), 'mileage_rate.created', 'mileage_rate', $id, null, [
            'vehicle_type' => $vehicleType,
            'rate_per_km_myr' => $rate,
        ], $ip, $ua);
        return $id;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function changeSubscriptionPlan(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $planCode = Validator::inAllowlist($input['plan_code'] ?? null, ['starter', 'business', 'professional']);
        if ($planCode === null || !isset($this->plans[$planCode])) {
            throw new RuntimeException('Invalid subscription plan.');
        }

        $plan = $this->plans[$planCode];
        $activeSeats = $this->users->countActiveSeats($companyId);
        if ($activeSeats > (int) $plan['max_employees']) {
            throw new RuntimeException('Cannot downgrade: active employees (' . $activeSeats . ') exceed plan limit (' . $plan['max_employees'] . ').');
        }

        $today = gmdate('Y-m-d');
        $end = gmdate('Y-m-d', time() + 30 * 86400);
        $subId = $this->companies->createSubscription($companyId, [
            'plan_code' => $planCode,
            'plan_name' => $plan['name'],
            'monthly_price_myr' => $plan['price_myr'],
            'max_employees' => $plan['max_employees'],
            'status' => 'active',
            'current_period_start' => $today,
            'current_period_end' => $end,
            'billing_notes' => 'Plan updated by Company Admin (MVP manual billing)',
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'subscription.changed', 'subscription', $subId, null, [
            'plan_code' => $planCode,
        ], $ip, $ua);

        return $subId;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createDelegation(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $delegateId = Validator::positiveInt($input['delegate_user_id'] ?? null);
        $scope = Validator::inAllowlist($input['scope'] ?? 'all', ['all', 'trips', 'claims', 'advances']) ?? 'all';
        $startsAt = Validator::dateYmd($input['starts_at'] ?? null);
        $endsAt = Validator::dateYmd($input['ends_at'] ?? null);

        if ($delegateId === null || $startsAt === null || $endsAt === null || $endsAt < $startsAt) {
            throw new RuntimeException('Valid delegate user and date range are required.');
        }
        if ($delegateId === $ctx->userId()) {
            throw new RuntimeException('You cannot delegate approvals to yourself.');
        }
        if ($this->users->findInCompany($companyId, $delegateId) === null) {
            throw new RuntimeException('Delegate user does not belong to your company.');
        }

        $id = $this->companies->createDelegation(
            $companyId,
            $ctx->userId(),
            $delegateId,
            $scope,
            $startsAt . ' 00:00:00',
            $endsAt . ' 23:59:59',
            $ctx->userId()
        );

        $this->audit->log($companyId, $ctx->userId(), 'delegation.created', 'approval_delegation', $id, null, [
            'delegate_user_id' => $delegateId,
            'scope' => $scope,
        ], $ip, $ua);

        return $id;
    }
}
