<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use RuntimeException;
use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\TenantContext;
use TripClaim\Security\Validator;

abstract class BaseController
{
    /** @var callable(): ?TenantContext */
    protected $contextGetter;

    /**
     * @param callable(): ?TenantContext $contextGetter
     */
    public function __construct(callable $contextGetter)
    {
        $this->contextGetter = $contextGetter;
    }

    protected function ctx(): TenantContext
    {
        $ctx = ($this->contextGetter)();
        if (!$ctx instanceof TenantContext) {
            throw new RuntimeException('Authentication required.');
        }
        return $ctx;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function ok(array $data = [], int $status = 200): Response
    {
        return Response::json(['success' => true, 'data' => $data], $status);
    }

    protected function handleException(Throwable $e): Response
    {
        $message = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'An unexpected server error occurred.';

        $status = 400;
        if (str_starts_with($message, 'Forbidden')) {
            $status = 403;
        } elseif (str_contains($message, 'not found') || str_contains($message, 'Not found')) {
            $status = 404;
        } elseif (str_contains($message, 'Authentication required')) {
            $status = 401;
        }

        return Response::json([
            'success' => false,
            'error' => $message,
        ], $status);
    }

    protected function intParam(array $params, string $key): int
    {
        $val = Validator::positiveInt($params[$key] ?? null);
        if ($val === null) {
            throw new RuntimeException('Invalid identifier parameter.');
        }
        return $val;
    }
}
