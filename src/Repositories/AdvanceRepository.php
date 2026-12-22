<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class AdvanceRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $companyId, int $advanceId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT ca.*, u.full_name AS employee_name, u.manager_user_id,
                       d.name AS department_name, d.manager_user_id AS department_manager_id,
                       bt.trip_code, bt.title AS trip_title
                FROM cash_advances ca
                INNER JOIN users u ON u.id = ca.user_id AND u.company_id = ca.company_id
                INNER JOIN departments d ON d.id = ca.department_id AND d.company_id = ca.company_id
                LEFT JOIN business_trips bt ON bt.id = ca.business_trip_id AND bt.company_id = ca.company_id
                WHERE ca.company_id = :company_id AND ca.id = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= $this->forUpdateClause();
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':company_id' => $companyId, ':id' => $advanceId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $companyId, ?int $userId = null, ?string $status = null): array
    {
        $sql = 'SELECT ca.*, u.full_name AS employee_name, d.name AS department_name, bt.trip_code
                FROM cash_advances ca
                INNER JOIN users u ON u.id = ca.user_id AND u.company_id = ca.company_id
                INNER JOIN departments d ON d.id = ca.department_id AND d.company_id = ca.company_id
                LEFT JOIN business_trips bt ON bt.id = ca.business_trip_id AND bt.company_id = ca.company_id
                WHERE ca.company_id = :company_id';
        $params = [':company_id' => $companyId];

        if ($userId !== null) {
            $sql .= ' AND ca.user_id = :user_id';
            $params[':user_id'] = $userId;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND ca.status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY ca.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO cash_advances (
                company_id, advance_code, user_id, department_id, business_trip_id,
                purpose, requested_amount_myr, status, needed_by_date, created_at, updated_at
             ) VALUES (
                :company_id, :code, :user_id, :dept_id, :trip_id,
                :purpose, :req_amt, 'requested', :needed_by, :created_at, :updated_at
             )"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':code' => $data['advance_code'],
            ':user_id' => $data['user_id'],
            ':dept_id' => $data['department_id'],
            ':trip_id' => $data['business_trip_id'] ?? null,
            ':purpose' => $data['purpose'],
            ':req_amt' => $data['requested_amount_myr'],
            ':needed_by' => $data['needed_by_date'] ?? null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function approve(int $companyId, int $advanceId, int $approverId, string $approvedAmount): void
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "UPDATE cash_advances
             SET status = 'approved', approved_amount_myr = :amt, approved_by = :approver,
                 approved_at = :approved_at, updated_at = :updated_at
             WHERE company_id = :company_id AND id = :id"
        );
        $stmt->execute([
            ':amt' => $approvedAmount,
            ':approver' => $approverId,
            ':approved_at' => $now,
            ':updated_at' => $now,
            ':company_id' => $companyId,
            ':id' => $advanceId,
        ]);
    }

    public function reject(int $companyId, int $advanceId, int $approverId): void
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "UPDATE cash_advances
             SET status = 'rejected', approved_by = :approver, approved_at = :approved_at, updated_at = :updated_at
             WHERE company_id = :company_id AND id = :id"
        );
        $stmt->execute([
            ':approver' => $approverId,
            ':approved_at' => $now,
            ':updated_at' => $now,
            ':company_id' => $companyId,
            ':id' => $advanceId,
        ]);
    }

    public function markDisbursed(int $companyId, int $advanceId, int $disburserId, string $amount, string $ref): void
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "UPDATE cash_advances
             SET status = 'disbursed', disbursed_amount_myr = :disbursed_amt, remaining_balance_myr = :rem_amt,
                 disbursed_by = :disburser, disbursed_at = :disbursed_at, disbursement_ref = :ref, updated_at = :updated_at
             WHERE company_id = :company_id AND id = :id"
        );
        $stmt->execute([
            ':disbursed_amt' => $amount,
            ':rem_amt' => $amount,
            ':disburser' => $disburserId,
            ':disbursed_at' => $now,
            ':ref' => $ref,
            ':updated_at' => $now,
            ':company_id' => $companyId,
            ':id' => $advanceId,
        ]);
    }

    public function updateSettlementBalances(int $companyId, int $advanceId, string $settledAmount, string $remainingBalance, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE cash_advances
             SET settled_amount_myr = :settled, remaining_balance_myr = :remaining,
                 status = :status, updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':settled' => $settledAmount,
            ':remaining' => $remainingBalance,
            ':status' => $status,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $advanceId,
        ]);
    }

    public function recordSettlement(
        int $companyId,
        int $advanceId,
        ?int $claimId,
        string $type,
        string $amountMyr,
        ?string $refNo,
        ?string $notes,
        int $recordedBy
    ): int {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO advance_settlements (
                company_id, cash_advance_id, expense_claim_id, settlement_type,
                amount_myr, reference_no, notes, recorded_by, settled_at, created_at
             ) VALUES (
                :company_id, :adv_id, :claim_id, :type,
                :amt, :ref, :notes, :recorder, :settled_at, :created_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':adv_id' => $advanceId,
            ':claim_id' => $claimId,
            ':type' => $type,
            ':amt' => $amountMyr,
            ':ref' => $refNo,
            ':notes' => $notes,
            ':recorder' => $recordedBy,
            ':settled_at' => $now,
            ':created_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listOutstanding(int $companyId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT ca.*, u.full_name AS employee_name, d.name AS department_name
             FROM cash_advances ca
             INNER JOIN users u ON u.id = ca.user_id AND u.company_id = ca.company_id
             INNER JOIN departments d ON d.id = ca.department_id AND d.company_id = ca.company_id
             WHERE ca.company_id = :company_id
               AND ca.status IN ('disbursed', 'partially_settled')
             ORDER BY ca.disbursed_at ASC"
        );
        $stmt->execute([':company_id' => $companyId]);
        return $stmt->fetchAll();
    }
}
