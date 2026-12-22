<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\Validator;
use TripClaim\Services\BudgetService;
use TripClaim\Services\DashboardService;
use TripClaim\Services\ReimbursementService;

final class ApiFinanceController extends BaseController
{
    private ReimbursementService $reimbursements;
    private BudgetService $budgets;
    private DashboardService $dashboard;

    public function __construct(
        callable $contextGetter,
        ReimbursementService $reimbursements,
        BudgetService $budgets,
        DashboardService $dashboard
    ) {
        parent::__construct($contextGetter);
        $this->reimbursements = $reimbursements;
        $this->budgets = $budgets;
        $this->dashboard = $dashboard;
    }

    public function dashboard(Request $request): Response
    {
        try {
            return $this->ok($this->dashboard->getDashboardData($this->ctx()));
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function reimbursements(Request $request): Response
    {
        try {
            $status = Validator::optionalString($request->query('status'), 40);
            return $this->ok(['reimbursements' => $this->reimbursements->listVisible($this->ctx(), $status)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function updatePayment(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $this->reimbursements->updatePaymentStatus($this->ctx(), $id, $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Reimbursement status updated.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function exportCsv(Request $request): Response
    {
        try {
            $csv = $this->reimbursements->exportCsv($this->ctx());
            return Response::csv('tripclaim_reimbursements_' . gmdate('Ymd') . '.csv', $csv);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function exportPdf(Request $request): Response
    {
        try {
            $pdf = $this->reimbursements->exportPdf($this->ctx());
            return Response::binary($pdf, 'application/pdf', 'tripclaim_reimbursements_' . gmdate('Ymd') . '.pdf', false);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function budgets(Request $request): Response
    {
        try {
            return $this->ok(['budgets' => $this->budgets->listWithAlerts($this->ctx())]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function storeBudget(Request $request): Response
    {
        try {
            $id = $this->budgets->create($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['budget_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
