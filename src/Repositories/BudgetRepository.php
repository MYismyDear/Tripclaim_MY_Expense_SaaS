<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class BudgetRepository extends BaseTenantRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listWithUtilization(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT b.*,
                    d.name AS department_name,
                    p.name AS project_name,
                    bt.title AS trip_title,
                    COALESCE((
                        SELECT SUM(ec.total_myr_amount)
                        FROM expense_claims ec
                        WHERE ec.company_id = b.company_id
                          AND ec.status NOT IN ('draft', 'rejected')
                          AND (
                              (b.scope_type = 'department' AND ec.department_id = b.department_id) OR
                              (b.scope_type = 'project' AND ec.project_id = b.project_id) OR
                              (b.scope_type = 'trip' AND ec.business_trip_id = b.business_trip_id)
                          )
                          AND DATE(COALESCE(ec.submitted_at, ec.created_at)) BETWEEN b.period_start AND b.period_end
                    ), 0.00) AS utilized_myr
             FROM budgets b
             LEFT JOIN departments d ON d.id = b.department_id AND d.company_id = b.company_id
             LEFT JOIN projects p ON p.id = b.project_id AND p.company_id = b.company_id
             LEFT JOIN business_trips bt ON bt.id = b.business_trip_id AND bt.company_id = b.company_id
             WHERE b.company_id = :company_id
             ORDER BY b.period_start DESC, b.id DESC"
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO budgets (
                company_id, scope_type, department_id, project_id, business_trip_id,
                period_type, period_start, period_end, budget_amount_myr,
                alert_threshold_pct, hard_limit, created_by, created_at, updated_at
             ) VALUES (
                :company_id, :scope_type, :dept_id, :project_id, :trip_id,
                :period_type, :p_start, :p_end, :amount,
                :threshold, :hard_limit, :created_by, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':scope_type' => $data['scope_type'],
            ':dept_id' => $data['department_id'] ?? null,
            ':project_id' => $data['project_id'] ?? null,
            ':trip_id' => $data['business_trip_id'] ?? null,
            ':period_type' => $data['period_type'],
            ':p_start' => $data['period_start'],
            ':p_end' => $data['period_end'],
            ':amount' => $data['budget_amount_myr'],
            ':threshold' => $data['alert_threshold_pct'] ?? 80,
            ':hard_limit' => $data['hard_limit'] ?? 0,
            ':created_by' => $data['created_by'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }
}
