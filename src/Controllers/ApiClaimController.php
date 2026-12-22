<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\Validator;
use TripClaim\Services\ApprovalService;
use TripClaim\Services\ClaimService;
use TripClaim\Services\ReimbursementService;

final class ApiClaimController extends BaseController
{
    private ClaimService $claims;
    private ApprovalService $approvals;
    private ReimbursementService $reimbursements;

    public function __construct(
        callable $contextGetter,
        ClaimService $claims,
        ApprovalService $approvals,
        ReimbursementService $reimbursements
    ) {
        parent::__construct($contextGetter);
        $this->claims = $claims;
        $this->approvals = $approvals;
        $this->reimbursements = $reimbursements;
    }

    public function index(Request $request): Response
    {
        try {
            $status = Validator::optionalString($request->query('status'), 40);
            return $this->ok(['claims' => $this->claims->listVisible($this->ctx(), $status)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function show(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            return $this->ok(['claim' => $this->claims->getDetail($this->ctx(), $id)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->claims->createDraft($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['claim_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function addItem(Request $request, array $params): Response
    {
        try {
            $claimId = $this->intParam($params, 'id');
            $result = $this->claims->addItem($this->ctx(), $claimId, $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok($result, 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function submit(Request $request, array $params): Response
    {
        try {
            $claimId = $this->intParam($params, 'id');
            $this->claims->submitClaim($this->ctx(), $claimId, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Expense claim submitted for approval.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function managerDecide(Request $request, array $params): Response
    {
        try {
            $claimId = $this->intParam($params, 'id');
            $decision = (string) ($request->input('decision') ?? '');
            $comments = $request->input('comments');
            $this->approvals->decideClaimManagerStage(
                $this->ctx(),
                $claimId,
                $decision,
                is_string($comments) ? $comments : null,
                $request->ip(),
                $request->userAgent()
            );
            return $this->ok(['message' => 'Manager decision recorded.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function financeDecide(Request $request, array $params): Response
    {
        try {
            $claimId = $this->intParam($params, 'id');
            $decision = (string) ($request->input('decision') ?? '');
            $comments = $request->input('comments');
            $this->approvals->decideClaimFinanceStage(
                $this->ctx(),
                $claimId,
                $decision,
                is_string($comments) ? $comments : null,
                $request->ip(),
                $request->userAgent()
            );
            return $this->ok(['message' => 'Finance verification decision recorded.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function uploadReceipt(Request $request, array $params): Response
    {
        try {
            $itemId = $this->intParam($params, 'itemId');
            $file = $request->file('receipt');
            if ($file === null) {
                return Response::json(['success' => false, 'error' => 'Receipt file is required.'], 400);
            }
            $result = $this->claims->uploadReceipt(
                $this->ctx(),
                $itemId,
                $file,
                $request->allInput(),
                true,
                $request->ip(),
                $request->userAgent()
            );
            return $this->ok($result, 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function downloadReceipt(Request $request, array $params): Response
    {
        try {
            $receiptId = $this->intParam($params, 'id');
            $inline = ($request->query('inline') ?? '0') === '1';
            $access = $this->claims->authorizeReceiptAccess($this->ctx(), $receiptId, $request->ip(), $request->userAgent());
            $receipt = $access['receipt'];
            return Response::fileStream(
                $access['path'],
                (string) $receipt['mime_type'],
                (string) $receipt['original_filename'],
                $inline
            );
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function verifyReceipt(Request $request, array $params): Response
    {
        try {
            $receiptId = $this->intParam($params, 'id');
            $this->reimbursements->verifyReceipt($this->ctx(), $receiptId, $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Receipt & e-Invoice metadata verified.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function ocrReceipt(Request $request, array $params): Response
    {
        try {
            $receiptId = $this->intParam($params, 'id');
            $data = $this->claims->runReceiptOcr($this->ctx(), $receiptId, $request->ip(), $request->userAgent());
            return $this->ok(['ocr' => $data]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
