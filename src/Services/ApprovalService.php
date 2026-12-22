<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Integrations\MailerInterface;
use TripClaim\Integrations\WhatsAppNotifierInterface;
use TripClaim\Repositories\ClaimRepository;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Repositories\ReimbursementRepository;
use TripClaim\Repositories\TripRepository;
use TripClaim\Repositories\UserRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\FinancialMath;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class ApprovalService
{
    private TripRepository $trips;
    private ClaimRepository $claims;
    private CompanyRepository $companies;
    private UserRepository $users;
    private ReimbursementRepository $reimbursements;
    private CashAdvanceService $advances;
    private NotificationRepository $notifications;
    private AuditLogger $audit;
    private MailerInterface $mailer;
    private WhatsAppNotifierInterface $whatsapp;

    public function __construct(
        TripRepository $trips,
        ClaimRepository $claims,
        CompanyRepository $companies,
        UserRepository $users,
        ReimbursementRepository $reimbursements,
        CashAdvanceService $advances,
        NotificationRepository $notifications,
        AuditLogger $audit,
        MailerInterface $mailer,
        WhatsAppNotifierInterface $whatsapp
    ) {
        $this->trips = $trips;
        $this->claims = $claims;
        $this->companies = $companies;
        $this->users = $users;
        $this->reimbursements = $reimbursements;
        $this->advances = $advances;
        $this->notifications = $notifications;
        $this->audit = $audit;
        $this->mailer = $mailer;
        $this->whatsapp = $whatsapp;
    }

    public function decideTrip(TenantContext $ctx, int $tripId, string $decision, ?string $comments, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $action = Validator::inAllowlist($decision, ['approved', 'rejected', 'revision_requested']);
        if ($action === null) {
            throw new RuntimeException('Invalid approval action.');
        }

        $safeComments = Validator::optionalString($comments, 1000);
        if (in_array($action, ['rejected', 'revision_requested'], true) && $safeComments === null) {
            throw new RuntimeException('Comments are required when rejecting or requesting revision.');
        }

        Database::transaction(function () use ($ctx, $companyId, $tripId, $action, $safeComments, $ip, $ua): void {
            $trip = $this->trips->findById($companyId, $tripId, true);
            if ($trip === null) {
                throw new RuntimeException('Business trip not found.');
            }
            if (!in_array($trip['status'], ['submitted', 'under_review'], true)) {
                throw new RuntimeException('Trip is not awaiting approval.');
            }
            if ((int) $trip['user_id'] === $ctx->userId()) {
                throw new RuntimeException('Self-approval is strictly prohibited.');
            }

            $delegatedFrom = $this->resolveDelegation($companyId, $ctx, $trip, 'trips');
            $approvedAt = $action === 'approved' ? gmdate('Y-m-d H:i:s') : null;

            $this->trips->updateStatus($companyId, $tripId, $action, $approvedAt);
            $this->trips->recordApproval($companyId, $tripId, $ctx->userId(), $action, $safeComments, $delegatedFrom);

            $this->notifications->create(
                $companyId,
                (int) $trip['user_id'],
                'Trip ' . str_replace('_', ' ', $action),
                'Business trip ' . $trip['trip_code'] . ' (' . $trip['title'] . ') was marked as ' . $action . '.',
                'business_trip',
                $tripId
            );

            $this->audit->log($companyId, $ctx->userId(), 'trip.' . $action, 'business_trip', $tripId, [
                'status' => $trip['status'],
            ], [
                'status' => $action,
                'delegated_from' => $delegatedFrom,
            ], $ip, $ua);
        });
    }

    public function decideClaimManagerStage(TenantContext $ctx, int $claimId, string $decision, ?string $comments, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $action = Validator::inAllowlist($decision, ['approved', 'rejected', 'revision_requested']);
        if ($action === null) {
            throw new RuntimeException('Invalid approval action.');
        }

        $safeComments = Validator::optionalString($comments, 1000);
        if (in_array($action, ['rejected', 'revision_requested'], true) && $safeComments === null) {
            throw new RuntimeException('Comments are required when rejecting or requesting revision.');
        }

        Database::transaction(function () use ($ctx, $companyId, $claimId, $action, $safeComments, $ip, $ua): void {
            $claim = $this->claims->findById($companyId, $claimId, true);
            if ($claim === null) {
                throw new RuntimeException('Expense claim not found.');
            }
            if (!in_array($claim['status'], ['submitted', 'under_review'], true)) {
                throw new RuntimeException('Claim is not awaiting manager approval.');
            }
            if ((int) $claim['user_id'] === $ctx->userId()) {
                throw new RuntimeException('Self-approval is strictly prohibited.');
            }

            $delegatedFrom = $this->resolveDelegation($companyId, $ctx, $claim, 'claims');
            $nextStatus = $action === 'approved' ? 'manager_approved' : $action;
            $nextStage = $action === 'approved' ? 2 : 0;

            $this->claims->updateStatus($companyId, $claimId, $nextStatus, $nextStage);
            $this->claims->recordApproval($companyId, $claimId, $ctx->userId(), 'Manager Review', 1, $action, $safeComments, $delegatedFrom);

            $this->notifications->create(
                $companyId,
                (int) $claim['user_id'],
                'Claim ' . str_replace('_', ' ', $nextStatus),
                'Expense claim ' . $claim['claim_code'] . ' status updated to ' . $nextStatus . '.',
                'expense_claim',
                $claimId
            );

            $this->audit->log($companyId, $ctx->userId(), 'claim.manager_' . $action, 'expense_claim', $claimId, [
                'status' => $claim['status'],
            ], [
                'status' => $nextStatus,
                'delegated_from' => $delegatedFrom,
            ], $ip, $ua);
        });
    }

    public function decideClaimFinanceStage(TenantContext $ctx, int $claimId, string $decision, ?string $comments, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $action = Validator::inAllowlist($decision, ['approved', 'rejected', 'revision_requested']);
        if ($action === null) {
            throw new RuntimeException('Invalid finance decision.');
        }
        if (!$ctx->hasPermission('claim.verify_finance')) {
            throw new RuntimeException('Forbidden: Finance verification permission required.');
        }

        $safeComments = Validator::optionalString($comments, 1000);
        if (in_array($action, ['rejected', 'revision_requested'], true) && $safeComments === null) {
            throw new RuntimeException('Comments are required when rejecting or requesting revision.');
        }

        $ownerNotify = null;
        Database::transaction(function () use ($ctx, $companyId, $claimId, $action, $safeComments, $ip, $ua, &$ownerNotify): void {
            $claim = $this->claims->findById($companyId, $claimId, true);
            if ($claim === null) {
                throw new RuntimeException('Expense claim not found.');
            }
            if ($claim['status'] !== 'manager_approved') {
                throw new RuntimeException('Claim must be manager-approved before Finance verification.');
            }
            if ((int) $claim['user_id'] === $ctx->userId()) {
                throw new RuntimeException('Self-verification is strictly prohibited.');
            }

            if ($action !== 'approved') {
                $this->claims->updateStatus($companyId, $claimId, $action, 0);
                $this->claims->recordApproval($companyId, $claimId, $ctx->userId(), 'Finance Verification', 2, $action, $safeComments);
                $this->notifications->create(
                    $companyId,
                    (int) $claim['user_id'],
                    'Claim ' . str_replace('_', ' ', $action),
                    'Finance marked claim ' . $claim['claim_code'] . ' as ' . $action . '.',
                    'expense_claim',
                    $claimId
                );
                $this->audit->log($companyId, $ctx->userId(), 'claim.finance_' . $action, 'expense_claim', $claimId, [
                    'status' => $claim['status'],
                ], [
                    'status' => $action,
                ], $ip, $ua);
                return;
            }

            $grossTotal = (string) $claim['total_myr_amount'];
            $offset = '0.00';
            $payable = $grossTotal;

            if (!empty($claim['cash_advance_id'])) {
                $reconciled = $this->advances->reconcileClaimAgainstAdvance(
                    $companyId,
                    (int) $claim['cash_advance_id'],
                    $claimId,
                    $grossTotal,
                    $ctx->userId()
                );
                $offset = $reconciled['offset_myr'];
                $payable = $reconciled['additional_reimbursement_myr'];
            }

            $this->claims->updateTotals($companyId, $claimId, $grossTotal, $offset, $payable);
            $now = gmdate('Y-m-d H:i:s');
            $finalClaimStatus = FinancialMath::compare($payable, '0.00', 2) === 0 ? 'paid' : 'approved';
            $this->claims->updateStatus($companyId, $claimId, $finalClaimStatus, 3, null, $now, $finalClaimStatus === 'paid' ? $now : null);
            $this->claims->recordApproval($companyId, $claimId, $ctx->userId(), 'Finance Verification', 2, 'verified', $safeComments);

            if ($this->reimbursements->findByClaimId($companyId, $claimId) === null) {
                $reimbCode = 'RMB-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $this->reimbursements->create($companyId, [
                    'reimbursement_code' => $reimbCode,
                    'expense_claim_id' => $claimId,
                    'payee_user_id' => (int) $claim['user_id'],
                    'gross_claim_myr' => $grossTotal,
                    'advance_deducted_myr' => $offset,
                    'payable_amount_myr' => $payable,
                    'status' => $finalClaimStatus === 'paid' ? 'paid' : 'approved',
                    'payment_method' => $finalClaimStatus === 'paid' ? 'offset_only' : 'bank_transfer_manual',
                ]);
            }

            $this->notifications->create(
                $companyId,
                (int) $claim['user_id'],
                'Claim Finance Approved',
                'Claim ' . $claim['claim_code'] . ' verified. Net payable: RM' . $payable . '.',
                'expense_claim',
                $claimId
            );

            $this->audit->log($companyId, $ctx->userId(), 'claim.finance_approved', 'expense_claim', $claimId, [
                'status' => 'manager_approved',
            ], [
                'status' => $finalClaimStatus,
                'advance_offset_myr' => $offset,
                'net_payable_myr' => $payable,
            ], $ip, $ua);

            $ownerNotify = $this->users->findInCompany($companyId, (int) $claim['user_id']);
        });

        if (is_array($ownerNotify)) {
            $this->mailer->send(
                (string) $ownerNotify['email'],
                'TripClaim MY: Expense Claim Approved',
                'Your expense claim #' . $claimId . ' has passed Finance verification.'
            );
            if (!empty($ownerNotify['phone'])) {
                $this->whatsapp->sendTemplate((string) $ownerNotify['phone'], 'claim_approved', [
                    'claim_id' => $claimId,
                ]);
            }
        }
    }

    /**
     * Verifies approver authority (assigned manager, department manager, company_admin escalation, or active delegation).
     *
     * @param array<string, mixed> $record
     */
    private function resolveDelegation(int $companyId, TenantContext $ctx, array $record, string $scope): ?int
    {
        if ($ctx->roleCode() === 'company_admin') {
            return null;
        }

        $assignedMgr = !empty($record['manager_user_id']) ? (int) $record['manager_user_id'] : null;
        $deptMgr = !empty($record['department_manager_id']) ? (int) $record['department_manager_id'] : null;
        $primaryApprover = $assignedMgr ?? $deptMgr;

        if ($primaryApprover === $ctx->userId()) {
            return null;
        }

        if ($primaryApprover !== null && $this->companies->hasActiveDelegation($companyId, $primaryApprover, $ctx->userId(), $scope)) {
            return $primaryApprover;
        }

        // Fallback: if claimant is a manager without an assigned higher manager, another manager in company or admin can approve
        if ($ctx->roleCode() === 'manager' && ($primaryApprover === null || $primaryApprover === (int) $record['user_id'])) {
            return null;
        }

        if ($ctx->hasPermission('trip.approve') || $ctx->hasPermission('claim.approve_manager')) {
            if ((int) ($record['department_id'] ?? 0) === $ctx->departmentId()) {
                return null;
            }
        }

        throw new RuntimeException('Forbidden: you are not an authorized approver for this submission.');
    }
}
