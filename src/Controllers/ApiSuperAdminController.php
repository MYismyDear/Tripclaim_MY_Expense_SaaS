<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Services\SuperAdminService;

final class ApiSuperAdminController extends BaseController
{
    private SuperAdminService $platform;

    public function __construct(callable $contextGetter, SuperAdminService $platform)
    {
        parent::__construct($contextGetter);
        $this->platform = $platform;
    }

    public function companies(Request $request): Response
    {
        try {
            return $this->ok(['companies' => $this->platform->listCompanies($this->ctx())]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function setCompanyStatus(Request $request, array $params): Response
    {
        try {
            $companyId = $this->intParam($params, 'id');
            $status = (string) ($request->input('status') ?? '');
            $this->platform->setCompanyStatus($this->ctx(), $companyId, $status, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Company status updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function updateSubscription(Request $request, array $params): Response
    {
        try {
            $companyId = $this->intParam($params, 'id');
            $subId = $this->platform->updateCompanySubscription($this->ctx(), $companyId, $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['subscription_id' => $subId, 'message' => 'Subscription updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function auditLogs(Request $request): Response
    {
        try {
            return $this->ok(['logs' => $this->platform->getPlatformAuditLogs($this->ctx())]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
