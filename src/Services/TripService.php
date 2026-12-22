<?php

declare(strict_types=1);

namespace TripClaim\Services;

use RuntimeException;
use TripClaim\Repositories\TripRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

final class TripService
{
    private TripRepository $trips;
    private AuditLogger $audit;

    public function __construct(TripRepository $trips, AuditLogger $audit)
    {
        $this->trips = $trips;
        $this->audit = $audit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listVisible(TenantContext $ctx, ?string $status = null): array
    {
        $companyId = $ctx->requireCompanyId();
        if ($ctx->hasPermission('claim.view_all') || $ctx->roleCode() === 'company_admin' || $ctx->roleCode() === 'finance') {
            return $this->trips->list($companyId, null, null, $status);
        }
        if ($ctx->hasPermission('trip.view_team')) {
            return $this->trips->list($companyId, null, $ctx->departmentId(), $status);
        }
        return $this->trips->list($companyId, $ctx->userId(), null, $status);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(TenantContext $ctx, array $input, string $ip, string $ua): int
    {
        $companyId = $ctx->requireCompanyId();
        $title = Validator::requiredString($input['title'] ?? null, 3, 180);
        $destination = Validator::requiredString($input['destination'] ?? null, 2, 180);
        $depDate = Validator::dateYmd($input['departure_date'] ?? null);
        $retDate = Validator::dateYmd($input['return_date'] ?? null);
        $purpose = Validator::requiredString($input['business_purpose'] ?? null, 5, 2000);
        $departmentId = Validator::positiveInt($input['department_id'] ?? $ctx->departmentId());
        $projectId = Validator::positiveInt($input['project_id'] ?? null);
        $estBudget = Validator::decimal($input['estimated_budget_myr'] ?? '0.00', 2, true);
        $transport = Validator::requiredString($input['transportation_method'] ?? null, 2, 80);
        $accommodation = Validator::optionalString($input['accommodation_requirements'] ?? null, 1000);
        $notes = Validator::optionalString($input['additional_notes'] ?? null, 1000);
        $submitNow = filter_var($input['submit'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if ($title === null || $destination === null || $depDate === null || $retDate === null || $purpose === null || $departmentId === null || $estBudget === null || $transport === null) {
            throw new RuntimeException('Missing or invalid required business trip fields.');
        }

        if ($retDate < $depDate) {
            throw new RuntimeException('Return date cannot be earlier than departure date.');
        }

        $tripCode = 'TR-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $status = $submitNow ? 'submitted' : 'draft';

        $id = $this->trips->create($companyId, [
            'trip_code' => $tripCode,
            'user_id' => $ctx->userId(),
            'department_id' => $departmentId,
            'project_id' => $projectId,
            'title' => $title,
            'destination' => $destination,
            'departure_date' => $depDate,
            'return_date' => $retDate,
            'business_purpose' => $purpose,
            'estimated_budget_myr' => $estBudget,
            'transportation_method' => $transport,
            'accommodation_requirements' => $accommodation,
            'additional_notes' => $notes,
            'status' => $status,
            'submitted_at' => $submitNow ? gmdate('Y-m-d H:i:s') : null,
        ]);

        $this->audit->log($companyId, $ctx->userId(), 'trip.created', 'business_trip', $id, null, [
            'trip_code' => $tripCode,
            'status' => $status,
            'estimated_budget_myr' => $estBudget,
        ], $ip, $ua);

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetail(TenantContext $ctx, int $tripId): array
    {
        $companyId = $ctx->requireCompanyId();
        $trip = $this->trips->findById($companyId, $tripId);
        if ($trip === null) {
            throw new RuntimeException('Business trip not found.');
        }

        $isOwner = (int) $trip['user_id'] === $ctx->userId();
        $isTeamMgr = $ctx->hasPermission('trip.view_team') && (int) $trip['department_id'] === $ctx->departmentId();
        $isCompanyScope = $ctx->roleCode() === 'company_admin' || $ctx->roleCode() === 'finance';

        if (!$isOwner && !$isTeamMgr && !$isCompanyScope) {
            throw new RuntimeException('Forbidden: cannot view this business trip.');
        }

        $trip['approvals'] = $this->trips->getApprovals($companyId, $tripId);
        return $trip;
    }

    public function activateApprovedTrip(TenantContext $ctx, int $tripId, string $ip, string $ua): void
    {
        $companyId = $ctx->requireCompanyId();
        $trip = $this->trips->findById($companyId, $tripId);
        if ($trip === null || (int) $trip['user_id'] !== $ctx->userId()) {
            throw new RuntimeException('Business trip not found.');
        }
        if ($trip['status'] !== 'approved') {
            throw new RuntimeException('Only approved trips can become active.');
        }
        $this->trips->updateStatus($companyId, $tripId, 'active');
        $this->audit->log($companyId, $ctx->userId(), 'trip.activated', 'business_trip', $tripId, ['status' => 'approved'], ['status' => 'active'], $ip, $ua);
    }
}
