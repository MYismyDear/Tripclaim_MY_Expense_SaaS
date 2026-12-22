<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Repositories\BudgetRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\FinancialMath;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class BudgetService
{
    private BudgetRepository $budgets;
    private AuditLogger $audit;

    public function __construct(BudgetRepository $budgets, AuditLogger $audit)
    {
        $this->budgets = $budgets;
        $this->audit = $audit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listWithAlerts(TenantContext $ctx): array
    {
        $companyId = $ctx->requireCompanyId();
        $rows = $this->budgets->listWithUtilization($companyId);

        foreach ($rows as &$row) {
            $budgetAmt = FinancialMath::normalize((string) $row['budget_amount_myr'], 2);
            $utilized = FinancialMath::normalize((string) ($row['utilized_myr'] ?? '0.00'), 2);
            $remaining = FinancialMath::sub($budgetAmt, $utilized, 2);

            $pct = FinancialMath::compare($budgetAmt, '0.00', 2) > 0
                ? FinancialMath::mul(FinancialMath::div($utilized, $budgetAmt, 4), '100', 2)
                : '0.00';

            $threshold = (string) $row['alert_threshold_pct'];
            $alertState = 'healthy';
            if (FinancialMath::compare($pct, '100.00', 2) >= 0) {
                $alertState = 'exceeded';
            } elseif (FinancialMath::compare($pct, $threshold, 2) >= 0) {
                $alertState = 'warning';
            }

            $row['utilized_myr'] = $utilized;
            $row['remaining_myr'] = $remaining;
            $row['utilization_pct'] = $pct;
            $row['alert_state'] = $alertState;
        }
        unset($row);

        return $rows;
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $scopeType = Validator::inAllowlist($input['scope_type'] ?? null, ['department', 'project', 'trip']);
        $periodType = Validator::inAllowlist($input['period_type'] ?? 'monthly', ['monthly', 'quarterly', 'annual', 'trip']);
        $periodStart = Validator::dateYmd($input['period_start'] ?? null);
        $periodEnd = Validator::dateYmd($input['period_end'] ?? null);
        $amount = Validator::decimal($input['budget_amount_myr'] ?? null, 2);
        $threshold = Validator::positiveInt($input['alert_threshold_pct'] ?? 80) ?? 80;
        $hardLimit = filter_var($input['hard_limit'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        if ($scopeType === null || $periodType === null || $periodStart === null || $periodEnd === null || $amount === null || $periodEnd < $periodStart) {
            throw new RuntimeException('Invalid budget parameters.');
        }

        $deptId = $scopeType === 'department' ? Validator::positiveInt($input['department_id'] ?? null) : null;
        $projectId = $scopeType === 'project' ? Validator::positiveInt($input['project_id'] ?? null) : null;
        $tripId = $scopeType === 'trip' ? Validator::positiveInt($input['business_trip_id'] ?? null) : null;

        if ($scopeType === 'department' && $deptId === null) {
            throw new RuntimeException('Department is required for department budget.');
        }
        if ($scopeType === 'project' && $projectId === null) {
            throw new RuntimeException('Project is required for project budget.');
        }
        if ($scopeType === 'trip' && $tripId === null) {
            throw new RuntimeException('Business trip is required for trip budget.');
        }

        $id = $this->budgets->create($companyId, [
            'scope_type' => $scopeType,
            'department_id' => $deptId,
            'project_id' => $projectId,
            'business_trip_id' => $tripId,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'budget_amount_myr' => $amount,
            'alert_threshold_pct' => min(100, $threshold),
            'hard_limit' => $hardLimit,
            'created_by' => $ctx->userId(),
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'budget.created', 'budget', $id, null, [
            'scope_type' => $scopeType,
            'budget_amount_myr' => $amount,
        ], $ip, $ua);

        return $id;
    }
}
