<?php

declare(strict_types=1);

namespace TripClaim\Controllers;

use Throwable;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Core\View;
use TripClaim\Services\AuthService;

final class WebController extends BaseController
{
    private View $view;
    private AuthService $auth;

    public function __construct(callable $contextGetter, View $view, AuthService $auth)
    {
        parent::__construct($contextGetter);
        $this->view = $view;
        $this->auth = $auth;
    }

    public function home(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }
        return Response::redirect('/login');
    }

    public function loginPage(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }

        $errorParam = (string) ($request->query('error') ?? '');
        $message = match ($errorParam) {
            'company_suspended' => 'Your company account is currently suspended. Contact support.',
            'verified' => 'Email verified successfully. You may now sign in.',
            default => '',
        };

        $html = $this->view->render('auth/login', [
            'pageTitle' => 'Sign In — TripClaim MY',
            'flashMessage' => $message,
            'flashType' => $errorParam === 'verified' ? 'success' : ($message !== '' ? 'danger' : ''),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function registerPage(Request $request): Response
    {
        if (!empty($_SESSION['user_id'])) {
            return Response::redirect('/dashboard');
        }

        $html = $this->view->render('auth/register', [
            'pageTitle' => 'Register Company — TripClaim MY',
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function forgotPasswordPage(Request $request): Response
    {
        $html = $this->view->render('auth/forgot-password', [
            'pageTitle' => 'Forgot Password — TripClaim MY',
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function resetPasswordPage(Request $request): Response
    {
        $token = (string) ($request->query('token') ?? '');
        $html = $this->view->render('auth/reset-password', [
            'pageTitle' => 'Reset Password — TripClaim MY',
            'token' => $token,
            'tokenType' => 'password_reset',
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function acceptInvitePage(Request $request): Response
    {
        $token = (string) ($request->query('token') ?? '');
        $html = $this->view->render('auth/reset-password', [
            'pageTitle' => 'Activate Employee Account — TripClaim MY',
            'token' => $token,
            'tokenType' => 'employee_invite',
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function verifyEmail(Request $request): Response
    {
        $token = (string) ($request->query('token') ?? '');
        try {
            $this->auth->verifyEmailToken($token, $request->ip(), $request->userAgent());
            return Response::redirect('/login?error=verified');
        } catch (Throwable $e) {
            $html = $this->view->render('auth/login', [
                'pageTitle' => 'Email Verification — TripClaim MY',
                'flashMessage' => $e->getMessage(),
                'flashType' => 'danger',
            ], 'layouts/auth');
            return Response::html($html, 400);
        }
    }

    public function dashboard(Request $request): Response
    {
        $ctx = $this->ctx();
        $role = $ctx->roleCode();

        $template = match ($role) {
            'super_admin' => 'dashboards/super_admin',
            'company_admin' => 'dashboards/admin',
            'manager' => 'dashboards/manager',
            'finance' => 'dashboards/finance',
            default => 'dashboards/employee',
        };

        $html = $this->view->render($template, [
            'pageTitle' => 'Dashboard — TripClaim MY',
            'ctx' => $ctx,
            'activeTab' => 'overview',
        ], 'layouts/app');

        return Response::html($html);
    }
}
