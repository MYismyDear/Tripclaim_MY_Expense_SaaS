<?php

declare(strict_types=1);

namespace TripClaim\Core;

use PDO;
use TripClaim\Controllers\ApiAdvanceController;
use TripClaim\Controllers\ApiAuthController;
use TripClaim\Controllers\ApiClaimController;
use TripClaim\Controllers\ApiCompanyController;
use TripClaim\Controllers\ApiFinanceController;
use TripClaim\Controllers\ApiSuperAdminController;
use TripClaim\Controllers\ApiTripController;
use TripClaim\Controllers\WebController;
use TripClaim\Integrations\CachedCurrencyProvider;
use TripClaim\Integrations\LogMailer;
use TripClaim\Integrations\MockOcrProvider;
use TripClaim\Integrations\MockWhatsAppNotifier;
use TripClaim\Middleware\AuthMiddleware;
use TripClaim\Middleware\CsrfMiddleware;
use TripClaim\Middleware\RbacMiddleware;
use TripClaim\Middleware\SubscriptionMiddleware;
use TripClaim\Repositories\AdvanceRepository;
use TripClaim\Repositories\BudgetRepository;
use TripClaim\Repositories\ClaimRepository;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Repositories\ReimbursementRepository;
use TripClaim\Repositories\TripRepository;
use TripClaim\Repositories\UserRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\FileUploadValidator;
use TripClaim\Security\RateLimiter;
use TripClaim\Security\SecurityHeaders;
use TripClaim\Security\SessionManager;
use TripClaim\Security\TenantContext;
use TripClaim\Services\ApprovalService;
use TripClaim\Services\AuthService;
use TripClaim\Services\BudgetService;
use TripClaim\Services\CashAdvanceService;
use TripClaim\Services\ClaimService;
use TripClaim\Services\CompanyService;
use TripClaim\Services\DashboardService;
use TripClaim\Services\ReimbursementService;
use TripClaim\Services\SuperAdminService;
use TripClaim\Services\TripService;

/**
 * Application container & router bootstrapper.
 */
final class App
{
    private ?TenantContext $tenantContext = null;

    /** @var array<string, mixed> */
    private array $appConfig;

    /** @var array<string, mixed> */
    private array $securityConfig;

    private PDO $pdo;

    /**
     * @param array<string, mixed> $appConfig
     * @param array<string, mixed> $securityConfig
     */
    public function __construct(PDO $pdo, array $appConfig, array $securityConfig)
    {
        $this->pdo = $pdo;
        $this->appConfig = $appConfig;
        $this->securityConfig = $securityConfig;
    }

    public function handle(Request $request): Response
    {
        date_default_timezone_set((string) ($this->appConfig['timezone'] ?? 'Asia/Kuala_Lumpur'));
        SessionManager::start($this->securityConfig['session'] ?? [], $request);

        $nonce = SecurityHeaders::generateNonce();
        $basePath = (string) (parse_url((string) ($this->appConfig['url'] ?? ''), PHP_URL_PATH) ?? '');
        $view = new View(__DIR__ . '/../Views', $nonce, $basePath);

        $contextGetter = fn(): ?TenantContext => $this->tenantContext;
        $contextSetter = function (TenantContext $ctx): void {
            $this->tenantContext = $ctx;
        };

        // Repositories & Security Services
        $userRepo = new UserRepository($this->pdo);
        $companyRepo = new CompanyRepository($this->pdo);
        $tripRepo = new TripRepository($this->pdo);
        $claimRepo = new ClaimRepository($this->pdo);
        $advanceRepo = new AdvanceRepository($this->pdo);
        $reimbRepo = new ReimbursementRepository($this->pdo);
        $budgetRepo = new BudgetRepository($this->pdo);
        $notifRepo = new NotificationRepository($this->pdo);

        $audit = new AuditLogger($this->pdo);
        $rateCfg = $this->securityConfig['rate_limit'] ?? [];
        $rateLimiter = new RateLimiter(
            $this->pdo,
            (int) ($rateCfg['login_max_attempts'] ?? 5),
            (int) ($rateCfg['login_window_seconds'] ?? 900)
        );
        $uploadValidator = new FileUploadValidator($this->securityConfig['uploads'] ?? []);

        $storagePath = (string) ($this->appConfig['storage_path'] ?? (__DIR__ . '/../../storage'));
        $mailer = new LogMailer($storagePath, (string) ($this->appConfig['mail_from_address'] ?? 'noreply@tripclaim.my'));
        $currencyProvider = new CachedCurrencyProvider($this->pdo);
        $ocrProvider = new MockOcrProvider();
        $whatsapp = new MockWhatsAppNotifier($storagePath);

        $plans = is_array($this->appConfig['subscriptions'] ?? null) ? $this->appConfig['subscriptions'] : [];
        $appUrl = (string) ($this->appConfig['url'] ?? '');

        // Domain Services
        $authService = new AuthService($this->pdo, $userRepo, $companyRepo, $rateLimiter, $audit, $mailer, $appUrl);
        $companyService = new CompanyService($companyRepo, $userRepo, $audit, $mailer, $plans, $appUrl);
        $tripService = new TripService($tripRepo, $audit);
        $claimService = new ClaimService($claimRepo, $companyRepo, $tripRepo, $advanceRepo, $currencyProvider, $ocrProvider, $uploadValidator, $audit, $storagePath);
        $advanceService = new CashAdvanceService($advanceRepo, $tripRepo, $audit);
        $approvalService = new ApprovalService($tripRepo, $claimRepo, $companyRepo, $userRepo, $reimbRepo, $advanceService, $notifRepo, $audit, $mailer, $whatsapp);
        $reimbService = new ReimbursementService($reimbRepo, $claimRepo, $notifRepo, $audit);
        $budgetService = new BudgetService($budgetRepo, $audit);
        $dashboardService = new DashboardService($this->pdo);
        $superAdminService = new SuperAdminService($companyRepo, $notifRepo, $audit, $plans);

        // Controllers
        $webCtrl = new WebController($contextGetter, $view, $authService);
        $authCtrl = new ApiAuthController($contextGetter, $authService);
        $tripCtrl = new ApiTripController($contextGetter, $tripService, $approvalService);
        $claimCtrl = new ApiClaimController($contextGetter, $claimService, $approvalService, $reimbService);
        $advCtrl = new ApiAdvanceController($contextGetter, $advanceService, $advanceRepo);
        $finCtrl = new ApiFinanceController($contextGetter, $reimbService, $budgetService, $dashboardService);
        $compCtrl = new ApiCompanyController($contextGetter, $companyService, $notifRepo);
        $platCtrl = new ApiSuperAdminController($contextGetter, $superAdminService);

        // Middleware
        $csrf = new CsrfMiddleware();
        $auth = new AuthMiddleware($this->pdo, $this->securityConfig['session'] ?? [], $plans, $contextSetter);
        $rbac = static fn(array $perms = [], array $roles = []): RbacMiddleware => new RbacMiddleware($contextGetter, $perms, $roles);
        $subFeature = static fn(string $feature): SubscriptionMiddleware => new SubscriptionMiddleware($contextGetter, $feature);

        $router = new Router();

        // Public Web Routes
        $router->get('/', [$webCtrl, 'home']);
        $router->get('/login', [$webCtrl, 'loginPage']);
        $router->get('/register', [$webCtrl, 'registerPage']);
        $router->get('/forgot-password', [$webCtrl, 'forgotPasswordPage']);
        $router->get('/reset-password', [$webCtrl, 'resetPasswordPage']);
        $router->get('/accept-invite', [$webCtrl, 'acceptInvitePage']);
        $router->get('/verify-email', [$webCtrl, 'verifyEmail']);

        // Authenticated Web Dashboard
        $router->get('/dashboard', [$webCtrl, 'dashboard'], [$auth]);

        // Auth API
        $router->post('/api/auth/register', [$authCtrl, 'register'], [$csrf]);
        $router->post('/api/auth/login', [$authCtrl, 'login'], [$csrf]);
        $router->post('/api/auth/logout', [$authCtrl, 'logout'], [$csrf, $auth]);
        $router->post('/api/auth/forgot-password', [$authCtrl, 'forgotPassword'], [$csrf]);
        $router->post('/api/auth/reset-password', [$authCtrl, 'resetPassword'], [$csrf]);
        $router->get('/api/auth/me', [$authCtrl, 'me'], [$auth]);

        // Dashboard & Notifications
        $router->get('/api/dashboard', [$finCtrl, 'dashboard'], [$auth]);
        $router->get('/api/notifications', [$compCtrl, 'notifications'], [$auth]);
        $router->post('/api/notifications/{id}/read', [$compCtrl, 'markNotificationRead'], [$csrf, $auth]);

        // Business Trips
        $router->get('/api/trips', [$tripCtrl, 'index'], [$auth]);
        $router->get('/api/trips/{id}', [$tripCtrl, 'show'], [$auth]);
        $router->post('/api/trips', [$tripCtrl, 'store'], [$csrf, $auth, $rbac(['trip.create'])]);
        $router->post('/api/trips/{id}/decide', [$tripCtrl, 'decide'], [$csrf, $auth, $rbac(['trip.approve'])]);
        $router->post('/api/trips/{id}/activate', [$tripCtrl, 'activate'], [$csrf, $auth, $rbac(['trip.create'])]);

        // Expense Claims & Receipts
        $router->get('/api/claims', [$claimCtrl, 'index'], [$auth]);
        $router->get('/api/claims/{id}', [$claimCtrl, 'show'], [$auth]);
        $router->post('/api/claims', [$claimCtrl, 'store'], [$csrf, $auth, $rbac(['claim.create'])]);
        $router->post('/api/claims/{id}/items', [$claimCtrl, 'addItem'], [$csrf, $auth, $rbac(['claim.create'])]);
        $router->post('/api/claims/{id}/submit', [$claimCtrl, 'submit'], [$csrf, $auth, $rbac(['claim.create'])]);
        $router->post('/api/claims/{id}/manager-decide', [$claimCtrl, 'managerDecide'], [$csrf, $auth, $rbac(['claim.approve_manager'])]);
        $router->post('/api/claims/{id}/finance-decide', [$claimCtrl, 'financeDecide'], [$csrf, $auth, $rbac(['claim.verify_finance'])]);

        $router->post('/api/expense-items/{itemId}/receipts', [$claimCtrl, 'uploadReceipt'], [$csrf, $auth, $rbac(['claim.create'])]);
        $router->get('/api/receipts/{id}/download', [$claimCtrl, 'downloadReceipt'], [$auth]);
        $router->post('/api/receipts/{id}/verify', [$claimCtrl, 'verifyReceipt'], [$csrf, $auth, $rbac(['claim.verify_finance'])]);
        $router->post('/api/receipts/{id}/ocr', [$claimCtrl, 'ocrReceipt'], [$csrf, $auth, $subFeature('ocr')]);

        // Cash Advances (Business / Professional)
        $router->get('/api/advances', [$advCtrl, 'index'], [$auth, $subFeature('cash_advances')]);
        $router->get('/api/advances/outstanding', [$advCtrl, 'outstanding'], [$auth, $rbac(['advance.settle', 'advance.approve']), $subFeature('cash_advances')]);
        $router->post('/api/advances', [$advCtrl, 'store'], [$csrf, $auth, $rbac(['advance.request']), $subFeature('cash_advances')]);
        $router->post('/api/advances/{id}/decide', [$advCtrl, 'decide'], [$csrf, $auth, $rbac(['advance.approve']), $subFeature('cash_advances')]);
        $router->post('/api/advances/{id}/disburse', [$advCtrl, 'disburse'], [$csrf, $auth, $rbac(['advance.settle']), $subFeature('cash_advances')]);
        $router->post('/api/advances/{id}/refund', [$advCtrl, 'refund'], [$csrf, $auth, $rbac(['advance.settle']), $subFeature('cash_advances')]);

        // Reimbursements, Budgets & Reports
        $router->get('/api/reimbursements', [$finCtrl, 'reimbursements'], [$auth]);
        $router->post('/api/reimbursements/{id}/payment', [$finCtrl, 'updatePayment'], [$csrf, $auth, $rbac(['reimbursement.manage'])]);
        $router->get('/api/reports/reimbursements.csv', [$finCtrl, 'exportCsv'], [$auth, $rbac(['reports.view_finance', 'reimbursement.manage'])]);
        $router->get('/api/reports/reimbursements.pdf', [$finCtrl, 'exportPdf'], [$auth, $rbac(['reports.view_finance', 'reimbursement.manage'])]);
        $router->get('/api/budgets', [$finCtrl, 'budgets'], [$auth, $subFeature('budgets')]);
        $router->post('/api/budgets', [$finCtrl, 'storeBudget'], [$csrf, $auth, $rbac(['company.budgets.manage']), $subFeature('budgets')]);

        // Company Administration
        $router->get('/api/company/overview', [$compCtrl, 'overview'], [$auth]);
        $router->post('/api/company/profile', [$compCtrl, 'updateProfile'], [$csrf, $auth, $rbac(['company.profile.manage'])]);
        $router->post('/api/company/departments', [$compCtrl, 'storeDepartment'], [$csrf, $auth, $rbac(['company.departments.manage'])]);
        $router->post('/api/company/projects', [$compCtrl, 'storeProject'], [$csrf, $auth, $rbac(['company.projects.manage'])]);
        $router->post('/api/company/employees', [$compCtrl, 'inviteEmployee'], [$csrf, $auth, $rbac(['company.users.manage'])]);
        $router->post('/api/company/employees/{id}', [$compCtrl, 'updateEmployee'], [$csrf, $auth, $rbac(['company.users.manage'])]);
        $router->post('/api/company/policies', [$compCtrl, 'savePolicy'], [$csrf, $auth, $rbac(['company.policies.manage'])]);
        $router->post('/api/company/mileage-rates', [$compCtrl, 'storeMileageRate'], [$csrf, $auth, $rbac(['company.policies.manage'])]);
        $router->post('/api/company/delegations', [$compCtrl, 'storeDelegation'], [$csrf, $auth, $rbac(['trip.approve', 'claim.approve_manager'])]);
        $router->post('/api/company/subscription', [$compCtrl, 'changeSubscription'], [$csrf, $auth, $rbac(['company.subscription.view'])]);
        $router->get('/api/audit-logs', [$compCtrl, 'auditLogs'], [$auth, $rbac(['audit.view_company'])]);

        // Super Admin Platform Routes
        $router->get('/api/platform/companies', [$platCtrl, 'companies'], [$auth, $rbac([], ['super_admin'])]);
        $router->post('/api/platform/companies/{id}/status', [$platCtrl, 'setCompanyStatus'], [$csrf, $auth, $rbac([], ['super_admin'])]);
        $router->post('/api/platform/companies/{id}/subscription', [$platCtrl, 'updateSubscription'], [$csrf, $auth, $rbac([], ['super_admin'])]);
        $router->get('/api/platform/audit-logs', [$platCtrl, 'auditLogs'], [$auth, $rbac([], ['super_admin'])]);

        $response = $router->dispatch($request);

        // Apply strict CORS allowlist only if explicitly configured
        $origin = $request->header('origin');
        $allowedOrigins = $this->securityConfig['cors_allowed_origins'] ?? [];
        if ($origin !== null && in_array($origin, $allowedOrigins, true)) {
            $response = $response
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Vary', 'Origin')
                ->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        return SecurityHeaders::apply($response, $request, $nonce);
    }
}
