<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Repositories\AdvanceRepository;
use TripClaim\Security\Validator;
use TripClaim\Services\CashAdvanceService;

final class ApiAdvanceController extends BaseController
{
    private CashAdvanceService $advances;
    private AdvanceRepository $advanceRepo;

    public function __construct(callable $contextGetter, CashAdvanceService $advances, AdvanceRepository $advanceRepo)
    {
        parent::__construct($contextGetter);
        $this->advances = $advances;
        $this->advanceRepo = $advanceRepo;
    }

    public function index(Request $request): Response
    {
        try {
            $status = Validator::optionalString($request->query('status'), 40);
            return $this->ok(['advances' => $this->advances->listVisible($this->ctx(), $status)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function outstanding(Request $request): Response
    {
        try {
            $ctx = $this->ctx();
            return $this->ok(['outstanding' => $this->advanceRepo->listOutstanding($ctx->requireCompanyId())]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->advances->requestAdvance($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['advance_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function decide(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $decision = (string) ($request->input('decision') ?? '');
            $approvedAmount = $request->input('approved_amount_myr');
            $this->advances->decideAdvance(
                $this->ctx(),
                $id,
                $decision,
                is_string($approvedAmount) || is_numeric($approvedAmount) ? (string) $approvedAmount : null,
                $request->ip(),
                $request->userAgent()
            );
            return $this->ok(['message' => 'Cash advance decision recorded.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function disburse(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $ref = (string) ($request->input('disbursement_ref') ?? '');
            $this->advances->disburseAdvance($this->ctx(), $id, $ref, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Cash advance marked as disbursed.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function refund(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $amount = (string) ($request->input('amount_myr') ?? '');
            $ref = (string) ($request->input('reference_no') ?? '');
            $this->advances->recordEmployeeRefund($this->ctx(), $id, $amount, $ref, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Employee refund recorded and advance reconciled.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
