<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Repositories\AdvanceRepository;
use TripClaim\Repositories\TripRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\FinancialMath;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class CashAdvanceService
{
    private AdvanceRepository $advances;
    private TripRepository $trips;
    private AuditLogger $audit;

    public function __construct(AdvanceRepository $advances, TripRepository $trips, AuditLogger $audit)
    {
        $this->advances = $advances;
        $this->trips = $trips;
        $this->audit = $audit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listVisible(TenantContext $ctx, ?string $status = null): array
    {
        $companyId = $ctx->requireCompanyId();
        if ($ctx->hasPermission('advance.settle') || $ctx->hasPermission('advance.approve') || $ctx->roleCode() === 'company_admin') {
            return $this->advances->list($companyId, null, $status);
        }
        return $this->advances->list($companyId, $ctx->userId(), $status);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function requestAdvance(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $purpose = Validator::requiredString($input['purpose'] ?? null, 5, 255);
        $amount = Validator::decimal($input['requested_amount_myr'] ?? null, 2);
        $departmentId = Validator::positiveInt($input['department_id'] ?? $ctx->departmentId());
        $tripId = Validator::positiveInt($input['business_trip_id'] ?? null);
        $neededBy = Validator::dateYmd($input['needed_by_date'] ?? null);

        if ($purpose === null || $amount === null || $departmentId === null) {
            throw new RuntimeException('Valid purpose, positive amount, and department are required.');
        }

        if ($tripId !== null) {
            $trip = $this->trips->findById($companyId, $tripId);
            if ($trip === null || (int) $trip['user_id'] !== $ctx->userId()) {
                throw new RuntimeException('Referenced business trip is invalid.');
            }
        }

        $code = 'ADV-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $id = $this->advances->create($companyId, [
            'advance_code' => $code,
            'user_id' => $ctx->userId(),
            'department_id' => $departmentId,
            'business_trip_id' => $tripId,
            'purpose' => $purpose,
            'requested_amount_myr' => $amount,
            'needed_by_date' => $neededBy,
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'advance.requested', 'cash_advance', $id, null, [
            'advance_code' => $code,
            'requested_amount_myr' => $amount,
        ], $ip, $ua);

        return $id;
    }

    public function decideAdvance(TenantContext $ctx, int $advanceId, string $decision, ?string $approvedAmount, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid advance decision.');
        }

        Database::transaction(function () use ($ctx, $companyId, $advanceId, $decision, $approvedAmount, $ip, $ua): void {
            $adv = $this->advances->findById($companyId, $advanceId, true);
            if ($adv === null) {
                throw new RuntimeException('Cash advance not found.');
            }
            if ($adv['status'] !== 'requested') {
                throw new RuntimeException('Only requested advances can be approved or rejected.');
            }
            if ((int) $adv['user_id'] === $ctx->userId()) {
                throw new RuntimeException('Self-approval is strictly prohibited.');
            }

            if ($decision === 'approved') {
                $amt = $approvedAmount !== null
                    ? (Validator::decimal($approvedAmount, 2) ?? throw new RuntimeException('Invalid approved amount.'))
                    : (string) $adv['requested_amount_myr'];
                if (FinancialMath::compare($amt, (string) $adv['requested_amount_myr'], 2) > 0) {
                    throw new RuntimeException('Approved amount cannot exceed requested amount.');
                }
                $this->advances->approve($companyId, $advanceId, $ctx->userId(), $amt);
            } else {
                $this->advances->reject($companyId, $advanceId, $ctx->userId());
            }

            $this->audit->log($companyId, $ctx->userId(), 'advance.' . $decision, 'cash_advance', $advanceId, [
                'status' => 'requested',
            ], [
                'status' => $decision,
            ], $ip, $ua);
        });
    }

    public function disburseAdvance(TenantContext $ctx, int $advanceId, string $reference, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $ref = Validator::requiredString($reference, 2, 100);
        if ($ref === null) {
            throw new RuntimeException('Disbursement reference is required.');
        }

        Database::transaction(function () use ($ctx, $companyId, $advanceId, $ref, $ip, $ua): void {
            $adv = $this->advances->findById($companyId, $advanceId, true);
            if ($adv === null) {
                throw new RuntimeException('Cash advance not found.');
            }
            if ($adv['status'] !== 'approved') {
                throw new RuntimeException('Only approved cash advances can be disbursed.');
            }

            $amount = (string) $adv['approved_amount_myr'];
            $this->advances->markDisbursed($companyId, $advanceId, $ctx->userId(), $amount, $ref);

            $this->audit->log($companyId, $ctx->userId(), 'advance.disbursed', 'cash_advance', $advanceId, [
                'status' => 'approved',
            ], [
                'status' => 'disbursed',
                'amount_myr' => $amount,
                'reference' => $ref,
            ], $ip, $ua);
        });
    }

    /**
     * Reconciles a disbursed advance against an approved expense claim inside the caller's transaction.
     *
     * Example: RM500.00 advance - RM430.00 expense => RM430.00 offset, RM70.00 remaining balance.
     *
     * @return array{offset_myr: string, remaining_balance_myr: string, additional_reimbursement_myr: string}
     */
    public function reconcileClaimAgainstAdvance(
        int $companyId,
        int $advanceId,
        int $claimId,
        string $approvedClaimMyr,
        int $actorUserId
    ): array {
        $adv = $this->advances->findById($companyId, $advanceId, true);
        if ($adv === null) {
            throw new RuntimeException('Linked cash advance not found.');
        }
        if (!in_array($adv['status'], ['disbursed', 'partially_settled'], true)) {
            throw new RuntimeException('Linked cash advance is not open for settlement.');
        }

        $disbursed = (string) $adv['disbursed_amount_myr'];
        $alreadySettled = (string) $adv['settled_amount_myr'];
        $availableBalance = (string) $adv['remaining_balance_myr'];

        if (FinancialMath::compare($approvedClaimMyr, $availableBalance, 2) >= 0) {
            $offset = $availableBalance;
            $additionalReimb = FinancialMath::sub($approvedClaimMyr, $availableBalance, 2);
            $newRemaining = '0.00';
            $newSettled = FinancialMath::add($alreadySettled, $offset, 2);
            $newStatus = 'settled';
        } else {
            $offset = $approvedClaimMyr;
            $additionalReimb = '0.00';
            $newRemaining = FinancialMath::sub($availableBalance, $offset, 2);
            $newSettled = FinancialMath::add($alreadySettled, $offset, 2);
            $newStatus = FinancialMath::compare($newRemaining, '0.00', 2) === 0 ? 'settled' : 'partially_settled';
        }

        if (FinancialMath::compare($newSettled, $disbursed, 2) > 0) {
            throw new RuntimeException('Settlement overflow detected.');
        }

        $this->advances->updateSettlementBalances($companyId, $advanceId, $newSettled, $newRemaining, $newStatus);
        if (FinancialMath::compare($offset, '0.00', 2) > 0) {
            $this->advances->recordSettlement(
                $companyId,
                $advanceId,
                $claimId,
                'expense_offset',
                $offset,
                null,
                'Automatic settlement against approved claim #' . $claimId,
                $actorUserId
            );
        }

        return [
            'offset_myr' => $offset,
            'remaining_balance_myr' => $newRemaining,
            'additional_reimbursement_myr' => $additionalReimb,
        ];
    }

    public function recordEmployeeRefund(TenantContext $ctx, int $advanceId, string $amountRaw, string $refRaw, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $amount = Validator::decimal($amountRaw, 2);
        $ref = Validator::requiredString($refRaw, 2, 100);
        if ($amount === null || $ref === null) {
            throw new RuntimeException('Valid refund amount and reference number are required.');
        }

        Database::transaction(function () use ($ctx, $companyId, $advanceId, $amount, $ref, $ip, $ua): void {
            $adv = $this->advances->findById($companyId, $advanceId, true);
            if ($adv === null) {
                throw new RuntimeException('Cash advance not found.');
            }
            if (!in_array($adv['status'], ['disbursed', 'partially_settled'], true)) {
                throw new RuntimeException('Cash advance has no outstanding balance.');
            }

            $remaining = (string) $adv['remaining_balance_myr'];
            if (FinancialMath::compare($amount, $remaining, 2) > 0) {
                throw new RuntimeException('Refund amount exceeds remaining balance (RM' . $remaining . ').');
            }

            $newRemaining = FinancialMath::sub($remaining, $amount, 2);
            $newSettled = FinancialMath::add((string) $adv['settled_amount_myr'], $amount, 2);
            $newStatus = FinancialMath::compare($newRemaining, '0.00', 2) === 0 ? 'settled' : 'partially_settled';

            $this->advances->updateSettlementBalances($companyId, $advanceId, $newSettled, $newRemaining, $newStatus);
            $this->advances->recordSettlement($companyId, $advanceId, null, 'employee_refund', $amount, $ref, 'Employee cash refund', $ctx->userId());

            $this->audit->log($companyId, $ctx->userId(), 'advance.refund_recorded', 'cash_advance', $advanceId, [
                'remaining_balance_myr' => $remaining,
            ], [
                'refund_myr' => $amount,
                'remaining_balance_myr' => $newRemaining,
                'status' => $newStatus,
            ], $ip, $ua);
        });
    }
}
