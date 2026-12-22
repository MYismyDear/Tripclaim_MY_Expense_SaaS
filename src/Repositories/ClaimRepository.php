<?php

declare(strict_types=1);

namespace TripClaim\Repositories;

final class ClaimRepository extends BaseTenantRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $companyId, int $claimId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT ec.*, u.full_name AS employee_name, u.manager_user_id,
                       d.name AS department_name, d.manager_user_id AS department_manager_id,
                       bt.trip_code, bt.title AS trip_title, p.name AS project_name
                FROM expense_claims ec
                INNER JOIN users u ON u.id = ec.user_id AND u.company_id = ec.company_id
                INNER JOIN departments d ON d.id = ec.department_id AND d.company_id = ec.company_id
                LEFT JOIN business_trips bt ON bt.id = ec.business_trip_id AND bt.company_id = ec.company_id
                LEFT JOIN projects p ON p.id = ec.project_id AND p.company_id = ec.company_id
                WHERE ec.company_id = :company_id AND ec.id = :id LIMIT 1';
        if ($forUpdate) {
            $sql .= $this->forUpdateClause();
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':company_id' => $companyId, ':id' => $claimId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $companyId, ?int $userId = null, ?int $departmentId = null, ?string $status = null): array
    {
        $sql = 'SELECT ec.*, u.full_name AS employee_name, d.name AS department_name, bt.trip_code
                FROM expense_claims ec
                INNER JOIN users u ON u.id = ec.user_id AND u.company_id = ec.company_id
                INNER JOIN departments d ON d.id = ec.department_id AND d.company_id = ec.company_id
                LEFT JOIN business_trips bt ON bt.id = ec.business_trip_id AND bt.company_id = ec.company_id
                WHERE ec.company_id = :company_id';
        $params = [':company_id' => $companyId];

        if ($userId !== null) {
            $sql .= ' AND ec.user_id = :user_id';
            $params[':user_id'] = $userId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND ec.department_id = :dept_id';
            $params[':dept_id'] = $departmentId;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND ec.status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY ec.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createClaim(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            "INSERT INTO expense_claims (
                company_id, claim_code, user_id, department_id, business_trip_id,
                project_id, cash_advance_id, title, total_myr_amount, advance_offset_myr,
                net_payable_myr, status, current_stage, created_at, updated_at
             ) VALUES (
                :company_id, :claim_code, :user_id, :dept_id, :trip_id,
                :project_id, :advance_id, :title, '0.00', '0.00',
                '0.00', 'draft', 0, :created_at, :updated_at
             )"
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':claim_code' => $data['claim_code'],
            ':user_id' => $data['user_id'],
            ':dept_id' => $data['department_id'],
            ':trip_id' => $data['business_trip_id'] ?? null,
            ':project_id' => $data['project_id'] ?? null,
            ':advance_id' => $data['cash_advance_id'] ?? null,
            ':title' => $data['title'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $item
     */
    public function addItem(int $companyId, int $claimId, array $item): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO expense_items (
                company_id, expense_claim_id, user_id, expense_date, category, description,
                original_amount, original_currency, exchange_rate, myr_amount, conversion_date,
                is_mileage, mileage_origin, mileage_destination, distance_km, vehicle_type,
                rate_per_km_myr, project_id, duplicate_fingerprint, policy_flag, created_at, updated_at
             ) VALUES (
                :company_id, :claim_id, :user_id, :expense_date, :category, :description,
                :orig_amt, :orig_curr, :fx_rate, :myr_amt, :conv_date,
                :is_mileage, :m_origin, :m_dest, :dist_km, :v_type,
                :rate_km, :project_id, :dup_fp, :policy_flag, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':claim_id' => $claimId,
            ':user_id' => $item['user_id'],
            ':expense_date' => $item['expense_date'],
            ':category' => $item['category'],
            ':description' => $item['description'],
            ':orig_amt' => $item['original_amount'],
            ':orig_curr' => $item['original_currency'],
            ':fx_rate' => $item['exchange_rate'],
            ':myr_amt' => $item['myr_amount'],
            ':conv_date' => $item['conversion_date'],
            ':is_mileage' => $item['is_mileage'] ?? 0,
            ':m_origin' => $item['mileage_origin'] ?? null,
            ':m_dest' => $item['mileage_destination'] ?? null,
            ':dist_km' => $item['distance_km'] ?? null,
            ':v_type' => $item['vehicle_type'] ?? null,
            ':rate_km' => $item['rate_per_km_myr'] ?? null,
            ':project_id' => $item['project_id'] ?? null,
            ':dup_fp' => $item['duplicate_fingerprint'],
            ':policy_flag' => $item['policy_flag'] ?? null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getItems(int $companyId, int $claimId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ei.*,
                    (SELECT COUNT(*) FROM receipts r WHERE r.company_id = ei.company_id AND r.expense_item_id = ei.id) AS receipt_count
             FROM expense_items ei
             WHERE ei.company_id = :company_id AND ei.expense_claim_id = :claim_id
             ORDER BY ei.expense_date ASC, ei.id ASC'
        );
        $stmt->execute([':company_id' => $companyId, ':claim_id' => $claimId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findItem(int $companyId, int $itemId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ei.*, ec.status AS claim_status
             FROM expense_items ei
             INNER JOIN expense_claims ec ON ec.id = ei.expense_claim_id AND ec.company_id = ei.company_id
             WHERE ei.company_id = :company_id AND ei.id = :item_id LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':item_id' => $itemId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function hasDuplicateFingerprint(int $companyId, string $fingerprint): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM expense_items ei
             INNER JOIN expense_claims ec ON ec.id = ei.expense_claim_id AND ec.company_id = ei.company_id
             WHERE ei.company_id = :company_id
               AND ei.duplicate_fingerprint = :fp
               AND ec.status <> 'rejected'"
        );
        $stmt->execute([':company_id' => $companyId, ':fp' => $fingerprint]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    public function hasDuplicateReceiptHash(int $companyId, string $sha256): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM receipts WHERE company_id = :company_id AND file_sha256 = :sha'
        );
        $stmt->execute([':company_id' => $companyId, ':sha' => $sha256]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    public function updateTotals(int $companyId, int $claimId, string $totalMyr, string $advanceOffsetMyr, string $netPayableMyr): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE expense_claims
             SET total_myr_amount = :total, advance_offset_myr = :offset,
                 net_payable_myr = :net, updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':total' => $totalMyr,
            ':offset' => $advanceOffsetMyr,
            ':net' => $netPayableMyr,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $claimId,
        ]);
    }

    public function updateStatus(int $companyId, int $claimId, string $status, int $stage, ?string $submittedAt = null, ?string $approvedAt = null, ?string $paidAt = null): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE expense_claims
             SET status = :status,
                 current_stage = :stage,
                 submitted_at = COALESCE(:submitted_at, submitted_at),
                 approved_at = COALESCE(:approved_at, approved_at),
                 paid_at = COALESCE(:paid_at, paid_at),
                 updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':stage' => $stage,
            ':submitted_at' => $submittedAt,
            ':approved_at' => $approvedAt,
            ':paid_at' => $paidAt,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $claimId,
        ]);
    }

    public function recordApproval(
        int $companyId,
        int $claimId,
        int $approverId,
        string $stageName,
        int $stepOrder,
        string $action,
        ?string $comments,
        ?int $delegatedFromId = null
    ): void {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO expense_approvals (
                company_id, expense_claim_id, approver_user_id, delegated_from_user_id,
                stage_name, step_order, action, comments, acted_at, created_at
             ) VALUES (
                :company_id, :claim_id, :approver_id, :delegated_from,
                :stage_name, :step_order, :action, :comments, :acted_at, :created_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':claim_id' => $claimId,
            ':approver_id' => $approverId,
            ':delegated_from' => $delegatedFromId,
            ':stage_name' => $stageName,
            ':step_order' => $stepOrder,
            ':action' => $action,
            ':comments' => $comments,
            ':acted_at' => $now,
            ':created_at' => $now,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getApprovals(int $companyId, int $claimId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ea.*, u.full_name AS approver_name
             FROM expense_approvals ea
             INNER JOIN users u ON u.id = ea.approver_user_id AND u.company_id = ea.company_id
             WHERE ea.company_id = :company_id AND ea.expense_claim_id = :claim_id
             ORDER BY ea.acted_at ASC'
        );
        $stmt->execute([':company_id' => $companyId, ':claim_id' => $claimId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createReceipt(int $companyId, array $data): int
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'INSERT INTO receipts (
                company_id, expense_item_id, uploaded_by, original_filename, stored_filename,
                storage_rel_path, mime_type, file_ext, file_size_bytes, file_sha256,
                doc_classification, einvoice_uuid, einvoice_supplier_tin, einvoice_invoice_no,
                einvoice_validated_at, ocr_status, ocr_extracted_json, created_at, updated_at
             ) VALUES (
                :company_id, :item_id, :uploaded_by, :orig_name, :stored_name,
                :rel_path, :mime, :ext, :size, :sha256,
                :doc_class, :einv_uuid, :einv_tin, :einv_no,
                :einv_at, :ocr_status, :ocr_json, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':company_id' => $companyId,
            ':item_id' => $data['expense_item_id'],
            ':uploaded_by' => $data['uploaded_by'],
            ':orig_name' => $data['original_filename'],
            ':stored_name' => $data['stored_filename'],
            ':rel_path' => $data['storage_rel_path'],
            ':mime' => $data['mime_type'],
            ':ext' => $data['file_ext'],
            ':size' => $data['file_size_bytes'],
            ':sha256' => $data['file_sha256'],
            ':doc_class' => $data['doc_classification'] ?? 'receipt',
            ':einv_uuid' => $data['einvoice_uuid'] ?? null,
            ':einv_tin' => $data['einvoice_supplier_tin'] ?? null,
            ':einv_no' => $data['einvoice_invoice_no'] ?? null,
            ':einv_at' => $data['einvoice_validated_at'] ?? null,
            ':ocr_status' => $data['ocr_status'] ?? 'none',
            ':ocr_json' => $data['ocr_extracted_json'] ?? null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findReceipt(int $companyId, int $receiptId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, ei.user_id AS owner_user_id, ec.department_id
             FROM receipts r
             INNER JOIN expense_items ei ON ei.id = r.expense_item_id AND ei.company_id = r.company_id
             INNER JOIN expense_claims ec ON ec.id = ei.expense_claim_id AND ec.company_id = ei.company_id
             WHERE r.company_id = :company_id AND r.id = :id LIMIT 1'
        );
        $stmt->execute([':company_id' => $companyId, ':id' => $receiptId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listReceiptsForClaim(int $companyId, int $claimId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*
             FROM receipts r
             INNER JOIN expense_items ei ON ei.id = r.expense_item_id AND ei.company_id = r.company_id
             WHERE r.company_id = :company_id AND ei.expense_claim_id = :claim_id
             ORDER BY r.id ASC'
        );
        $stmt->execute([':company_id' => $companyId, ':claim_id' => $claimId]);
        return $stmt->fetchAll();
    }

    public function updateReceiptVerification(int $companyId, int $receiptId, int $verifierId, ?string $einvUuid, ?string $einvTin, ?string $einvNo): bool
    {
        $now = $this->nowUtc();
        $stmt = $this->pdo->prepare(
            'UPDATE receipts
             SET verified_by = :verifier, verified_at = :verified_at,
                 einvoice_uuid = COALESCE(:einv_uuid, einvoice_uuid),
                 einvoice_supplier_tin = COALESCE(:einv_tin, einvoice_supplier_tin),
                 einvoice_invoice_no = COALESCE(:einv_no, einvoice_invoice_no),
                 updated_at = :updated_at
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':verifier' => $verifierId,
            ':verified_at' => $now,
            ':einv_uuid' => $einvUuid,
            ':einv_tin' => $einvTin,
            ':einv_no' => $einvNo,
            ':updated_at' => $now,
            ':company_id' => $companyId,
            ':id' => $receiptId,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function saveReceiptOcr(int $companyId, int $receiptId, string $status, string $ocrJson): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE receipts SET ocr_status = :status, ocr_extracted_json = :json, updated_at = :now
             WHERE company_id = :company_id AND id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':json' => $ocrJson,
            ':now' => $this->nowUtc(),
            ':company_id' => $companyId,
            ':id' => $receiptId,
        ]);
    }
}
