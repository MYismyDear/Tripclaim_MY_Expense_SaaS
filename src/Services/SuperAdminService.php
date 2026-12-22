<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class SuperAdminService
{
    private CompanyRepository $companies;
    private NotificationRepository $notifications;
    private AuditLogger $audit;

    /** @var array<string, array<string, mixed>> */
    private array $plans;

    /**
     * @param array<string, array<string, mixed>> $plans
     */
    public function __construct(
        CompanyRepository $companies,
        NotificationRepository $notifications,
        AuditLogger $audit,
        array $plans
    ) {
        $this->companies = $companies;
        $this->notifications = $notifications;
        $this->audit = $audit;
        $this->plans = $plans;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCompanies(TenantContext $ctx): array
    {
        if (!$ctx->isSuperAdmin()) {
            throw new RuntimeException('Forbidden: Super Admin access required.');
        }
        return $this->companies->listAllCompaniesForPlatform();
    }

    public function setCompanyStatus(TenantContext $ctx, int $companyId, string $status, string $ip, string $ua): void
    {
        if (!$ctx->isSuperAdmin()) {
            throw new RuntimeException('Forbidden: Super Admin access required.');
        }
        $validStatus = Validator::inAllowlist($status, ['active', 'suspended', 'closed']);
        if ($validStatus === null) {
            throw new RuntimeException('Invalid company status.');
        }

        $old = $this->companies->findById($companyId);
        if ($old === null) {
            throw new RuntimeException('Company not found.');
        }

        $this->companies->updateCompanyStatus($companyId, $validStatus);
        $this->audit->log(null, $ctx->userId(), 'platform.company_status_changed', 'company', $companyId, [
            'status' => $old['status'],
        ], [
            'status' => $validStatus,
        ], $ip, $ua);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateCompanySubscription(TenantContext $ctx, int $companyId, array $input, string $ip, string $ua): int
    {
        if (!$ctx->isSuperAdmin()) {
            throw new RuntimeException('Forbidden: Super Admin access required.');
        }
        $planCode = Validator::inAllowlist($input['plan_code'] ?? null, ['starter', 'business', 'professional']);
        $subStatus = Validator::inAllowlist($input['status'] ?? 'active', ['trial', 'active', 'past_due', 'cancelled', 'expired']);
        if ($planCode === null || $subStatus === null || !isset($this->plans[$planCode])) {
            throw new RuntimeException('Invalid subscription parameters.');
        }

        $plan = $this->plans[$planCode];
        $subId = $this->companies->createSubscription($companyId, [
            'plan_code' => $planCode,
            'plan_name' => $plan['name'],
            'monthly_price_myr' => $plan['price_myr'],
            'max_employees' => $plan['max_employees'],
            'status' => $subStatus,
            'current_period_start' => gmdate('Y-m-d'),
            'current_period_end' => gmdate('Y-m-d', time() + 30 * 86400),
            'last_payment_ref' => Validator::optionalString($input['last_payment_ref'] ?? null, 100),
            'last_payment_date' => Validator::dateYmd($input['last_payment_date'] ?? null),
            'billing_notes' => 'Managed by Super Admin',
        ]);

        $this->audit->log(null, $ctx->userId(), 'platform.subscription_updated', 'subscription', $subId, null, [
            'target_company_id' => $companyId,
            'plan_code' => $planCode,
            'status' => $subStatus,
        ], $ip, $ua);

        return $subId;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPlatformAuditLogs(TenantContext $ctx): array
    {
        if (!$ctx->isSuperAdmin()) {
            throw new RuntimeException('Forbidden: Super Admin access required.');
        }
        return $this->notifications->listPlatformAuditLogs(100);
    }
}
