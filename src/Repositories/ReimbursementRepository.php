<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class ReimbursementRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $companyId, int $reimbursementId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT r.*, ec.claim_code, ec.title AS claim_title, u.full_name AS payee_name, u.email AS payee_email
                FROM reimbursements r
                INNER JOIN expense_claims ec ON ec.id = r.expense_claim_id AND ec.company_id = r.company_id
                INNER JOIN users u ON u.id = r.payee_user_id AND u.company_id = r.company_id
                WHERE r.company_id = :company_id AND r.id = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= $this->forUpdateClause();
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':company_id' => $companyId, ':id' => $reimbursementId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByClaimId(int $companyId, int $claimId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM reimbursements WHERE company_id = :company_id AND expense_claim_id = :claim_id LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':claim_id' => $claimId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $companyId, ?int $payeeUserId = null, ?string $status = null): array
    {
        $sql = 'SELECT r.*, ec.claim_code, ec.title AS claim_title, u.full_name AS payee_name,
                       d.name AS department_name
                FROM reimbursements r
                INNER JOIN expense_claims ec ON ec.id = r.expense_claim_id AND ec.company_id = r.company_id
                INNER JOIN users u ON u.id = r.payee_user_id AND u.company_id = r.company_id
                INNER JOIN departments d ON d.id = ec.department_id AND d.company_id = ec.company_id
                WHERE r.company_id = :company_id';
        $params = [':company_id' => $companyId];

        if ($payeeUserId !== null) {
            $sql .= ' AND r.payee_user_id = :payee_id';
            $params[':payee_id'] = $payeeUserId;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND r.status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY r.created_at DESC';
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
            'INSERT INTO reimbursements (
                company_id, reimbursement_code, expense_claim_id, payee_user_id,
                gross_claim_myr, advance_deducted_myr, payable_amount_myr,
                status, payment_method, created_at, updated_at
             ) VALUES (
                :company_id, :code, :claim_id, :payee_id,
                :gross, :deducted, :payable,
                :status, :method, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':code' => $data['reimbursement_code'],
            ':claim_id' => $data['expense_claim_id'],
            ':payee_id' => $data['payee_user_id'],
            ':gross' => $data['gross_claim_myr'],
            ':deducted' => $data['advance_deducted_myr'],
            ':payable' => $data['payable_amount_myr'],
            ':status' => $data['status'] ?? 'approved',
            ':method' => $data['payment_method'] ?? 'bank_transfer_manual',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateStatusAndPayment(
        int $companyId,
        int $reimbursementId,
        string $status,
        string $paymentMethod,
        ?string $paymentReference,
        ?string $paymentDate,
        int $processedBy,
        ?string $notes
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE reimbursements
             SET status = :status,
                 payment_method = :method,
                 payment_reference = COALESCE(:pay_ref, payment_reference),
                 payment_date = COALESCE(:pay_date, payment_date),
                 processed_by = :processor,
                 notes = COALESCE(:notes, notes),
                 updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':method' => $paymentMethod,
            ':pay_ref' => $paymentReference,
            ':pay_date' => $paymentDate,
            ':processor' => $processedBy,
            ':notes' => $notes,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $reimbursementId,
        ]);
    }
}
