<?php

declare(strict_types=1);

namespace TripClaim\Services;

use PDO;
use TripClaim\Security\TenantContext;

final class DashboardService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Returns role-tailored KPI metrics and Chart.js datasets scoped strictly to TenantContext.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(TenantContext $ctx): array
    {
        if ($ctx->isSuperAdmin()) {
            return $this->getSuperAdminData();
        }

        $companyId = $ctx->requireCompanyId();
        $userId = $ctx->userId();
        $role = $ctx->roleCode();

        $myTrips = $this->scalar($companyId, 'SELECT COUNT(*) FROM business_trips WHERE company_id = :c AND user_id = :u', [':u' => $userId]);
        $myClaims = $this->scalar($companyId, 'SELECT COUNT(*) FROM expense_claims WHERE company_id = :c AND user_id = :u', [':u' => $userId]);
        $myPendingApprovals = $this->scalar($companyId, "SELECT COUNT(*) FROM expense_claims WHERE company_id = :c AND user_id = :u AND status IN ('submitted','under_review','manager_approved')", [':u' => $userId]);
        $myAdvances = $this->scalarStr($companyId, "SELECT COALESCE(SUM(remaining_balance_myr), 0.00) FROM cash_advances WHERE company_id = :c AND user_id = :u AND status IN ('disbursed','partially_settled')", [':u' => $userId]);
        $myReimbPending = $this->scalarStr($companyId, "SELECT COALESCE(SUM(payable_amount_myr), 0.00) FROM reimbursements WHERE company_id = :c AND payee_user_id = :u AND status <> 'paid' AND status <> 'rejected'", [':u' => $userId]);

        $kpis = [
            'my_trips' => $myTrips,
            'my_claims' => $myClaims,
            'pending_approvals' => $myPendingApprovals,
            'open_advances_myr' => $myAdvances,
            'pending_reimbursement_myr' => $myReimbPending,
        ];

        if ($role === 'manager') {
            $deptId = $ctx->departmentId() ?? 0;
            $kpis['pending_trip_requests'] = $this->scalar($companyId, "SELECT COUNT(*) FROM business_trips WHERE company_id = :c AND department_id = :d AND status IN ('submitted','under_review')", [':d' => $deptId]);
            $kpis['pending_expense_claims'] = $this->scalar($companyId, "SELECT COUNT(*) FROM expense_claims WHERE company_id = :c AND department_id = :d AND status IN ('submitted','under_review')", [':d' => $deptId]);
            $kpis['team_expenses_myr'] = $this->scalarStr($companyId, "SELECT COALESCE(SUM(total_myr_amount), 0.00) FROM expense_claims WHERE company_id = :c AND department_id = :d AND status NOT IN ('draft','rejected')", [':d' => $deptId]);
        } elseif ($role === 'finance') {
            $kpis['total_claims'] = $this->scalar($companyId, 'SELECT COUNT(*) FROM expense_claims WHERE company_id = :c', []);
            $kpis['pending_finance_review'] = $this->scalar($companyId, "SELECT COUNT(*) FROM expense_claims WHERE company_id = :c AND status = 'manager_approved'", []);
            $kpis['pending_payments_myr'] = $this->scalarStr($companyId, "SELECT COALESCE(SUM(payable_amount_myr), 0.00) FROM reimbursements WHERE company_id = :c AND status IN ('pending','under_review','approved','processing')", []);
            $kpis['outstanding_advances_myr'] = $this->scalarStr($companyId, "SELECT COALESCE(SUM(remaining_balance_myr), 0.00) FROM cash_advances WHERE company_id = :c AND status IN ('disbursed','partially_settled')", []);
        } elseif ($role === 'company_admin') {
            $kpis['total_employees'] = $this->scalar($companyId, 'SELECT COUNT(*) FROM users WHERE company_id = :c AND deleted_at IS NULL', []);
            $kpis['total_departments'] = $this->scalar($companyId, 'SELECT COUNT(*) FROM departments WHERE company_id = :c AND deleted_at IS NULL', []);
            $kpis['company_expenses_myr'] = $this->scalarStr($companyId, "SELECT COALESCE(SUM(total_myr_amount), 0.00) FROM expense_claims WHERE company_id = :c AND status NOT IN ('draft','rejected')", []);
            $kpis['total_budget_myr'] = $this->scalarStr($companyId, 'SELECT COALESCE(SUM(budget_amount_myr), 0.00) FROM budgets WHERE company_id = :c', []);
        }

        // Category breakdown for Chart.js
        $catStmt = $this->pdo->prepare(
            "SELECT ei.category, COALESCE(SUM(ei.myr_amount), 0.00) AS total_myr
             FROM expense_items ei
             INNER JOIN expense_claims ec ON ec.id = ei.expense_claim_id AND ec.company_id = ei.company_id
             WHERE ei.company_id = :c AND ec.status NOT IN ('draft', 'rejected')
             GROUP BY ei.category
             ORDER BY total_myr DESC"
        );
        $catStmt->execute([':c' => $companyId]);
        $categories = $catStmt->fetchAll();

        // Monthly spend trend (last 6 months)
        $trendStmt = $this->pdo->prepare(
            "SELECT SUBSTR(ei.expense_date, 1, 7) AS ym, COALESCE(SUM(ei.myr_amount), 0.00) AS total_myr
             FROM expense_items ei
             INNER JOIN expense_claims ec ON ec.id = ei.expense_claim_id AND ec.company_id = ei.company_id
             WHERE ei.company_id = :c AND ec.status NOT IN ('draft', 'rejected')
             GROUP BY SUBSTR(ei.expense_date, 1, 7)
             ORDER BY ym ASC
             LIMIT 6"
        );
        $trendStmt->execute([':c' => $companyId]);
        $trends = $trendStmt->fetchAll();

        return [
            'role' => $role,
            'kpis' => $kpis,
            'charts' => [
                'by_category' => $categories,
                'monthly_trend' => $trends,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getSuperAdminData(): array
    {
        $companies = (int) $this->pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
        $activeCompanies = (int) $this->pdo->query("SELECT COUNT(*) FROM companies WHERE status = 'active'")->fetchColumn();
        $totalUsers = (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn();
        $totalClaims = (int) $this->pdo->query('SELECT COUNT(*) FROM expense_claims')->fetchColumn();

        return [
            'role' => 'super_admin',
            'kpis' => [
                'total_companies' => $companies,
                'active_companies' => $activeCompanies,
                'total_users' => $totalUsers,
                'total_claims' => $totalClaims,
            ],
            'charts' => [
                'by_category' => [],
                'monthly_trend' => [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function scalar(int $companyId, string $sql, array $extra): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([':c' => $companyId], $extra));
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function scalarStr(int $companyId, string $sql, array $extra): string
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([':c' => $companyId], $extra));
        return number_format((float) $stmt->fetchColumn(), 2, '.', '');
    }
}
