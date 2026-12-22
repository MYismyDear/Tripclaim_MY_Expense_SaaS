<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Services\CompanyService;

final class ApiCompanyController extends BaseController
{
    private CompanyService $company;
    private NotificationRepository $notifications;

    public function __construct(
        callable $contextGetter,
        CompanyService $company,
        NotificationRepository $notifications
    ) {
        parent::__construct($contextGetter);
        $this->company = $company;
        $this->notifications = $notifications;
    }

    public function overview(Request $request): Response
    {
        try {
            return $this->ok($this->company->getOverview($this->ctx()));
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function updateProfile(Request $request): Response
    {
        try {
            $this->company->updateProfile($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Company profile updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function storeDepartment(Request $request): Response
    {
        try {
            $id = $this->company->createDepartment($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['department_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function storeProject(Request $request): Response
    {
        try {
            $id = $this->company->createProject($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['project_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function inviteEmployee(Request $request): Response
    {
        try {
            $res = $this->company->inviteEmployee($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['user_id' => $res['user_id'], 'message' => 'Employee invitation sent.'], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function updateEmployee(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $this->company->updateEmployee($this->ctx(), $id, $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Employee updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function savePolicy(Request $request): Response
    {
        try {
            $this->company->savePolicy($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Expense policy saved.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function storeMileageRate(Request $request): Response
    {
        try {
            $id = $this->company->addMileageRate($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['mileage_rate_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function storeDelegation(Request $request): Response
    {
        try {
            $id = $this->company->createDelegation($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['delegation_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function changeSubscription(Request $request): Response
    {
        try {
            $id = $this->company->changeSubscriptionPlan($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['subscription_id' => $id, 'message' => 'Subscription plan updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function notifications(Request $request): Response
    {
        try {
            $ctx = $this->ctx();
            if ($ctx->isSuperAdmin()) {
                return $this->ok(['notifications' => []]);
            }
            $list = $this->notifications->listForUser($ctx->requireCompanyId(), $ctx->userId());
            return $this->ok(['notifications' => $list]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function markNotificationRead(Request $request, array $params): Response
    {
        try {
            $ctx = $this->ctx();
            $id = $this->intParam($params, 'id');
            $this->notifications->markRead($ctx->requireCompanyId(), $ctx->userId(), $id);
            return $this->ok(['message' => 'Notification marked as read.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function auditLogs(Request $request): Response
    {
        try {
            $ctx = $this->ctx();
            return $this->ok(['logs' => $this->notifications->listCompanyAuditLogs($ctx->requireCompanyId())]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
