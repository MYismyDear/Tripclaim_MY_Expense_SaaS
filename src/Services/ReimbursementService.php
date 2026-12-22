<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Integrations\CsvExporter;
use TripClaim\Integrations\PdfExporter;
use TripClaim\Repositories\ClaimRepository;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Repositories\ReimbursementRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class ReimbursementService
{
    public const ALLOWED_STATUSES = ['pending', 'under_review', 'approved', 'rejected', 'processing', 'paid'];
    public const ALLOWED_METHODS = ['bank_transfer_manual', 'duitnow_manual', 'cheque', 'cash', 'offset_only'];

    private ReimbursementRepository $reimbursements;
    private ClaimRepository $claims;
    private NotificationRepository $notifications;
    private AuditLogger $audit;

    public function __construct(
        ReimbursementRepository $reimbursements,
        ClaimRepository $claims,
        NotificationRepository $notifications,
        AuditLogger $audit
    ) {
        $this->reimbursements = $reimbursements;
        $this->claims = $claims;
        $this->notifications = $notifications;
        $this->audit = $audit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listVisible(TenantContext $ctx, ?string $status = null): array
    {
        $companyId = $ctx->requireCompanyId();
        if ($ctx->hasPermission('reimbursement.manage') || $ctx->hasPermission('claim.view_all')) {
            return $this->reimbursements->list($companyId, null, $status);
        }
        return $this->reimbursements->list($companyId, $ctx->userId(), $status);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function verifyReceipt(TenantContext $ctx, int $receiptId, array $input, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        if (!$ctx->hasPermission('claim.verify_finance')) {
            throw new RuntimeException('Forbidden: Finance verification permission required.');
        }

        $einvUuid = Validator::optionalString($input['einvoice_uuid'] ?? null, 100);
        $einvTin = Validator::optionalString($input['einvoice_supplier_tin'] ?? null, 50);
        $einvNo = Validator::optionalString($input['einvoice_invoice_no'] ?? null, 100);

        $updated = $this->claims->updateReceiptVerification($companyId, $receiptId, $ctx->userId(), $einvUuid, $einvTin, $einvNo);
        if (!$updated) {
            throw new RuntimeException('Receipt not found.');
        }

        $this->audit->log($companyId, $ctx->userId(), 'receipt.verified', 'receipt', $receiptId, null, [
            'einvoice_uuid' => $einvUuid,
            'einvoice_supplier_tin' => $einvTin,
        ], $ip, $ua);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updatePaymentStatus(TenantContext $ctx, int $reimbursementId, array $input, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        if (!$ctx->hasPermission('reimbursement.manage')) {
            throw new RuntimeException('Forbidden: reimbursement management permission required.');
        }

        $newStatus = Validator::inAllowlist($input['status'] ?? null, self::ALLOWED_STATUSES);
        $method = Validator::inAllowlist($input['payment_method'] ?? 'bank_transfer_manual', self::ALLOWED_METHODS);
        $payRef = Validator::optionalString($input['payment_reference'] ?? null, 120);
        $payDate = Validator::dateYmd($input['payment_date'] ?? null);
        $notes = Validator::optionalString($input['notes'] ?? null, 255);

        if ($newStatus === null || $method === null) {
            throw new RuntimeException('Invalid reimbursement status or payment method.');
        }

        if ($newStatus === 'paid' && ($payRef === null || $payDate === null)) {
            throw new RuntimeException('Payment reference and payment date are required to mark as paid.');
        }

        Database::transaction(function () use (
            $ctx,
            $companyId,
            $reimbursementId,
            $newStatus,
            $method,
            $payRef,
            $payDate,
            $notes,
            $ip,
            $ua
        ): void {
            $record = $this->reimbursements->findById($companyId, $reimbursementId, true);
            if ($record === null) {
                throw new RuntimeException('Reimbursement record not found.');
            }
            if ($record['status'] === 'paid') {
                throw new RuntimeException('Reimbursement is already marked as paid and locked.');
            }

            $this->reimbursements->updateStatusAndPayment(
                $companyId,
                $reimbursementId,
                $newStatus,
                $method,
                $payRef,
                $payDate,
                $ctx->userId(),
                $notes
            );

            $claimId = (int) $record['expense_claim_id'];
            if ($newStatus === 'processing') {
                $this->claims->updateStatus($companyId, $claimId, 'processing', 3);
            } elseif ($newStatus === 'paid') {
                $this->claims->updateStatus($companyId, $claimId, 'paid', 4, null, null, gmdate('Y-m-d H:i:s'));
            } elseif ($newStatus === 'rejected') {
                $this->claims->updateStatus($companyId, $claimId, 'rejected', 0);
            }

            $this->notifications->create(
                $companyId,
                (int) $record['payee_user_id'],
                'Reimbursement ' . ucfirst($newStatus),
                'Reimbursement ' . $record['reimbursement_code'] . ' is now ' . $newStatus . ($payRef ? ' (Ref: ' . $payRef . ')' : '') . '.',
                'reimbursement',
                $reimbursementId
            );

            $this->audit->log($companyId, $ctx->userId(), 'reimbursement.status_changed', 'reimbursement', $reimbursementId, [
                'status' => $record['status'],
            ], [
                'status' => $newStatus,
                'payment_reference' => $payRef,
                'payment_date' => $payDate,
            ], $ip, $ua);
        });
    }

    public function exportCsv(TenantContext $ctx): string
    {
        $rows = $this->listVisible($ctx);
        $headers = [
            'Reimbursement Code',
            'Claim Code',
            'Employee',
            'Department',
            'Gross Claim (MYR)',
            'Advance Deducted (MYR)',
            'Net Payable (MYR)',
            'Status',
            'Payment Method',
            'Payment Reference',
            'Payment Date',
        ];

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['reimbursement_code'],
                $r['claim_code'],
                $r['payee_name'],
                $r['department_name'],
                $r['gross_claim_myr'],
                $r['advance_deducted_myr'],
                $r['payable_amount_myr'],
                $r['status'],
                $r['payment_method'],
                $r['payment_reference'] ?? '',
                $r['payment_date'] ?? '',
            ];
        }

        return CsvExporter::generate($headers, $data);
    }

    public function exportPdf(TenantContext $ctx): string
    {
        $rows = $this->listVisible($ctx);
        $lines = [
            'Generated UTC: ' . gmdate('Y-m-d H:i:s'),
            sprintf('%-16s | %-16s | %-18s | %-10s | %-10s | %-12s', 'Reimb Code', 'Claim Code', 'Payee', 'Payable RM', 'Status', 'Pay Date'),
            str_repeat('-', 92),
        ];

        foreach ($rows as $r) {
            $lines[] = sprintf(
                '%-16s | %-16s | %-18s | %10s | %-10s | %-12s',
                substr((string) $r['reimbursement_code'], 0, 16),
                substr((string) $r['claim_code'], 0, 16),
                substr((string) $r['payee_name'], 0, 18),
                (string) $r['payable_amount_myr'],
                substr((string) $r['status'], 0, 10),
                substr((string) ($r['payment_date'] ?? '-'), 0, 12)
            );
        }

        return PdfExporter::generateReport('TripClaim MY - Reimbursement Payment Report', $lines);
    }
}
