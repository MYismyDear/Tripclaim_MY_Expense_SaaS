<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Security\Csrf;
use TripClaim\Security\SessionManager;
use TripClaim\Services\AuthService;

final class ApiAuthController extends BaseController
{
    private AuthService $auth;

    public function __construct(callable $contextGetter, AuthService $auth)
    {
        parent::__construct($contextGetter);
        $this->auth = $auth;
    }

    public function register(Request $request): Response
    {
        try {
            $result = $this->auth->registerCompany($request->allInput(), $request->ip(), $request->userAgent());
            return $this->ok([
                'message' => 'Company registered. Please verify your email before signing in.',
                'company_id' => $result['company_id'],
                'user_id' => $result['user_id'],
            ], 201);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function login(Request $request): Response
    {
        try {
            $email = (string) ($request->input('email') ?? '');
            $password = (string) ($request->input('password') ?? '');
            $user = $this->auth->login($email, $password, $request->ip(), $request->userAgent());

            return $this->ok([
                'user' => [
                    'id' => (int) $user['id'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role_code' => $user['role_code'],
                    'company_id' => $user['company_id'] !== null ? (int) $user['company_id'] : null,
                ],
                'csrf_token' => Csrf::token(),
                'redirect' => '/dashboard',
            ]);
        } catch (Throwable $e) {
            return Response::json(['success' => false, 'error' => $e->getMessage()], 401);
        }
    }

    public function logout(Request $request): Response
    {
        SessionManager::destroy();
        return $this->ok(['redirect' => '/login']);
    }

    public function forgotPassword(Request $request): Response
    {
        try {
            $email = (string) ($request->input('email') ?? '');
            $this->auth->requestPasswordReset($email, $request->ip(), $request->userAgent());
            return $this->ok([
                'message' => 'If the email address exists, a password reset link has been sent.',
            ]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function resetPassword(Request $request): Response
    {
        try {
            $token = (string) ($request->input('token') ?? '');
            $password = (string) ($request->input('password') ?? '');
            $type = ($request->input('token_type') ?? 'password_reset') === 'employee_invite'
                ? 'employee_invite'
                : 'password_reset';

            $this->auth->resetPassword($token, $password, $type, $request->ip(), $request->userAgent());
            return $this->ok(['message' => 'Password updated successfully. You may now sign in.']);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }

    public function me(Request $request): Response
    {
        try {
            $ctx = $this->ctx();
            return $this->ok([
                'user_id' => $ctx->userId(),
                'company_id' => $ctx->companyId(),
                'role_code' => $ctx->roleCode(),
                'department_id' => $ctx->departmentId(),
                'full_name' => $ctx->fullName(),
                'email' => $ctx->email(),
                'permissions' => $ctx->permissions(),
                'csrf_token' => Csrf::token(),
            ]);
        } catch (Throwable $e) {
            return $this->handleException($e);
        }
    }
}
