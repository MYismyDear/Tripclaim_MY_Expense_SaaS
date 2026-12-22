<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\Validator;
use TripClaim\Services\ApprovalService;
use TripClaim\Services\TripService;

final class ApiTripController extends BaseController
{
    private TripService $trips;
    private ApprovalService $approvals;

    public function __construct(callable $contextGetter, TripService $trips, ApprovalService $approvals)
    {
        parent::__construct($contextGetter);
        $this->trips = $trips;
        $this->approvals = $approvals;
    }

    public function index(Request $request): Response
    {
        try {
            $status = Validator::optionalString($request->query('status'), 40);
            return $this->ok(['trips' => $this->trips->listVisible($this->ctx(), $status)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function show(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            return $this->ok(['trip' => $this->trips->getDetail($this->ctx(), $id)]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->trips->create($this->ctx(), $request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok(['trip_id' => $id], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function decide(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $decision = (string) ($request->input('decision') ?? '');
            $comments = $request->input('comments');
            $this->approvals->decideTrip(
                $this->ctx(),
                $id,
                $decision,
                is_string($comments) ? $comments : null,
                $request->ip(),
                $request->userAgent()
            );
            return $this->ok(['message' => 'Trip decision recorded.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function activate(Request $request, array $params): Response
    {
        try {
            $id = $this->intParam($params, 'id');
            $this->trips->activateApprovedTrip($this->ctx(), $id, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Trip is now active.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
