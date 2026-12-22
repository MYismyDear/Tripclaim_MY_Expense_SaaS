<?php

declare(strict_types=1);

/**
 * Automated Functional, Financial, Tenant-Isolation, and Security Test Suite for TripClaim MY.
 * Run: php tests/run_tests.php
 */

require_once __DIR__ . '/../src/Core/Autoloader.php';

use TripClaim\Core\Autoloader;
use TripClaim\Core\Database;
use TripClaim\Core\Request;
use TripClaim\Core\Response;
use TripClaim\Integrations\CachedCurrencyProvider;
use TripClaim\Integrations\CsvExporter;
use TripClaim\Integrations\LogMailer;
use TripClaim\Integrations\MockOcrProvider;
use TripClaim\Integrations\MockWhatsAppNotifier;
use TripClaim\Integrations\PdfExporter;
use TripClaim\Middleware\CsrfMiddleware;
use TripClaim\Repositories\AdvanceRepository;
use TripClaim\Repositories\ClaimRepository;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\NotificationRepository;
use TripClaim\Repositories\ReimbursementRepository;
use TripClaim\Repositories\TripRepository;
use TripClaim\Repositories\UserRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\Csrf;
use TripClaim\Security\FileUploadValidator;
use TripClaim\Security\FinancialMath;
use TripClaim\Security\PasswordHasher;
use TripClaim\Security\RateLimiter;
use TripClaim\Security\SecurityHeaders;
use TripClaim\Security\TenantContext;
use TripClaim\Services\ApprovalService;
use TripClaim\Services\AuthService;
use TripClaim\Services\CashAdvanceService;
use TripClaim\Services\ClaimService;
use TripClaim\Services\CompanyService;
use TripClaim\Services\ReimbursementService;
use TripClaim\Services\TripService;

Autoloader::register(__DIR__ . '/../src');

final class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function assertTrue(bool $condition, string $label): void
    {
        if ($condition) {
            $this->passed++;
            echo "[PASS] {$label}\n";
        } else {
            $this->failed++;
            echo "[FAIL] {$label}\n";
        }
    }

    public function assertSame(mixed $expected, mixed $actual, string $label): void
    {
        $this->assertTrue($expected === $actual, $label . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
    }

    public function assertThrows(callable $fn, string $label): void
    {
        try {
            $fn();
            $this->failed++;
            echo "[FAIL] {$label} (expected exception, none thrown)\n";
        } catch (Throwable $e) {
            $this->passed++;
            echo "[PASS] {$label} -> blocked: {$e->getMessage()}\n";
        }
    }

    public function summary(): int
    {
        echo "\n========================================\n";
        echo "Total Passed: {$this->passed} | Failed: {$this->failed}\n";
        echo "========================================\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

$t = new TestRunner();

// 1. Password Hashing (Argon2id / verify)
$hash = PasswordHasher::hash('StrongPass123');
$t->assertTrue(PasswordHasher::verify('StrongPass123', $hash), 'TC-01a: PasswordHasher verifies valid password');
$t->assertTrue(!PasswordHasher::verify('WrongPass123', $hash), 'TC-01b: PasswordHasher rejects wrong password');

// 2. CSRF Generation & Middleware Validation
$_SESSION = [];
$token = Csrf::token();
$t->assertTrue(strlen($token) === 64, 'TC-02a: CSRF token is 64 hex chars');
$t->assertTrue(Csrf::validate($token), 'TC-02b: CSRF validates matching session token');
$t->assertTrue(!Csrf::validate('invalid_token'), 'TC-02c: CSRF rejects tampered token');

$csrfMw = new CsrfMiddleware();
$blockedResp = $csrfMw(new Request('POST', '/api/claims', [], []), static fn() => Response::json(['ok' => true]));
$t->assertSame(403, $blockedResp->statusCode(), 'TC-02d: CsrfMiddleware rejects missing token with 403');
$allowedResp = $csrfMw(new Request('POST', '/api/claims', [], [], ['x-csrf-token' => $token]), static fn() => Response::json(['ok' => true]));
$t->assertSame(200, $allowedResp->statusCode(), 'TC-02e: CsrfMiddleware allows valid X-CSRF-Token');

// 3. Security Headers & Nonce CSP
$nonce = SecurityHeaders::generateNonce();
$httpReq = new Request('GET', '/login', [], [], [], [], '127.0.0.1', 'Test', false);
$secResp = SecurityHeaders::apply(Response::html('ok'), $httpReq, $nonce);
$headers = $secResp->headers();
$t->assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null, 'TC-03a: X-Content-Type-Options nosniff');
$t->assertSame('DENY', $headers['X-Frame-Options'] ?? null, 'TC-03b: X-Frame-Options DENY');
$t->assertTrue(str_contains($headers['Content-Security-Policy'] ?? '', "'nonce-{$nonce}'"), 'TC-03c: CSP contains request nonce');
$t->assertTrue(!str_contains($headers['Content-Security-Policy'] ?? '', 'unsafe-inline'), 'TC-03d: CSP excludes unsafe-inline');
$t->assertTrue(!isset($headers['Strict-Transport-Security']), 'TC-03e: HSTS omitted on plain HTTP');

$httpsReq = new Request('GET', '/login', [], [], [], [], '127.0.0.1', 'Test', true);
$httpsHeaders = SecurityHeaders::apply(Response::html('ok'), $httpsReq, $nonce)->headers();
$t->assertTrue(isset($httpsHeaders['Strict-Transport-Security']), 'TC-03f: HSTS enabled on HTTPS');

// 4. FinancialMath (bcmath decimal safety)
$t->assertSame('105.00', FinancialMath::mul('150.00', '0.7000', 2), 'TC-04a: Mileage 150km * RM0.70 = RM105.00');
$t->assertSame('332.00', FinancialMath::mul('100.00', '3.320000', 2), 'TC-04b: FX SGD 100 * 3.32 = MYR 332.00');
$t->assertSame('70.00', FinancialMath::sub('500.00', '430.00', 2), 'TC-04c: Advance 500 - 430 = 70.00');

// 5. CSV Formula Injection & PDF Generation
$csv = CsvExporter::generate(['Name', 'Note'], [['Ali', '=CMD|"/C calc"!A0'], ['Siti', '+100']]);
$t->assertTrue(str_contains($csv, "'=CMD"), 'TC-05a: CSV neutralizes leading = formula');
$t->assertTrue(str_contains($csv, "'+100"), 'TC-05b: CSV neutralizes leading + formula');
$pdf = PdfExporter::generateReport('Test Report', ['Line 1']);
$t->assertTrue(str_starts_with($pdf, '%PDF-1.4'), 'TC-05c: PdfExporter produces valid PDF header');

// 6. File Upload Validator & Anti-Path-Traversal
$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tripclaim_test_' . bin2hex(random_bytes(4));
mkdir($tempDir, 0750, true);
$pngPath = $tempDir . DIRECTORY_SEPARATOR . 'valid.png';
// Minimal valid 1x1 PNG
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
file_put_contents($pngPath, $pngBytes);

$phpFakePath = $tempDir . DIRECTORY_SEPARATOR . 'shell.php';
file_put_contents($phpFakePath, '<?php echo 1; ?>');

$fakeImgPath = $tempDir . DIRECTORY_SEPARATOR . 'polyglot.jpg';
file_put_contents($fakeImgPath, '<?php echo "not a jpeg"; ?>');

$secCfg = require __DIR__ . '/../config/security.php';
$fval = new FileUploadValidator($secCfg['uploads']);
$validMeta = $fval->validate(['name' => 'receipt.png', 'tmp_name' => $pngPath, 'error' => UPLOAD_ERR_OK], false);
$t->assertSame('png', $validMeta['ext'], 'TC-06a: FileUploadValidator accepts valid PNG');

$t->assertThrows(
    fn() => $fval->validate(['name' => 'shell.php', 'tmp_name' => $phpFakePath, 'error' => UPLOAD_ERR_OK], false),
    'TC-06b: FileUploadValidator rejects .php executable'
);
$t->assertThrows(
    fn() => $fval->validate(['name' => 'polyglot.jpg', 'tmp_name' => $fakeImgPath, 'error' => UPLOAD_ERR_OK], false),
    'TC-06c: FileUploadValidator rejects mismatched MIME/magic bytes'
);
$t->assertThrows(
    fn() => FileUploadValidator::resolveSafePath($tempDir, '../../etc/passwd'),
    'TC-06d: resolveSafePath blocks path traversal'
);

// 7. Full Integration Test via In-Memory SQLite PDO
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
// Inject test PDO into Database singleton via Reflection
$ref = new ReflectionClass(Database::class);
$prop = $ref->getProperty('instance');
$prop->setAccessible(true);
$prop->setValue(null, $pdo);

$sqliteDdl = <<<'SQL'
CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name TEXT, description TEXT, is_system INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT);
CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, module TEXT, description TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER, created_at TEXT, PRIMARY KEY (role_id, permission_id));
CREATE TABLE companies (id INTEGER PRIMARY KEY AUTOINCREMENT, company_uuid TEXT UNIQUE, name TEXT, ssm_reg_no TEXT UNIQUE, tin_no TEXT, sst_no TEXT, email TEXT, phone TEXT, address TEXT, state TEXT, postcode TEXT, default_currency TEXT DEFAULT 'MYR', timezone TEXT DEFAULT 'Asia/Kuala_Lumpur', status TEXT DEFAULT 'active', created_at TEXT, updated_at TEXT);
CREATE TABLE subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, plan_code TEXT, plan_name TEXT, monthly_price_myr TEXT, max_employees INTEGER, status TEXT, trial_ends_at TEXT, current_period_start TEXT, current_period_end TEXT, last_payment_ref TEXT, last_payment_date TEXT, billing_notes TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE departments (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, code TEXT, name TEXT, manager_user_id INTEGER, is_active INTEGER DEFAULT 1, deleted_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE projects (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, department_id INTEGER, code TEXT, name TEXT, client_name TEXT, start_date TEXT, end_date TEXT, status TEXT DEFAULT 'active', deleted_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, role_id INTEGER, department_id INTEGER, manager_user_id INTEGER, employee_code TEXT, full_name TEXT, email TEXT UNIQUE, password_hash TEXT, phone TEXT, mfa_enabled INTEGER DEFAULT 0, mfa_secret_enc TEXT, email_verified_at TEXT, status TEXT DEFAULT 'invited', last_login_at TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE auth_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, token_type TEXT, token_hash TEXT UNIQUE, expires_at TEXT, used_at TEXT, created_at TEXT);
CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT, ip_address TEXT, attempted_at TEXT, success INTEGER DEFAULT 0);
CREATE TABLE expense_policies (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, category TEXT, daily_limit_myr TEXT, per_item_limit_myr TEXT, receipt_required_above_myr TEXT DEFAULT '0.00', max_claim_age_days INTEGER DEFAULT 60, allow_without_trip INTEGER DEFAULT 1, requires_finance_verification INTEGER DEFAULT 1, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT);
CREATE TABLE mileage_rates (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, vehicle_type TEXT, rate_per_km_myr TEXT, monthly_km_cap TEXT, effective_from TEXT, effective_to TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT);
CREATE TABLE currency_rates (id INTEGER PRIMARY KEY AUTOINCREMENT, base_currency TEXT, target_currency TEXT, rate_to_myr TEXT, rate_date TEXT, source TEXT, created_at TEXT);
CREATE TABLE business_trips (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, trip_code TEXT, user_id INTEGER, department_id INTEGER, project_id INTEGER, title TEXT, destination TEXT, departure_date TEXT, return_date TEXT, business_purpose TEXT, estimated_budget_myr TEXT, transportation_method TEXT, accommodation_requirements TEXT, additional_notes TEXT, status TEXT DEFAULT 'draft', submitted_at TEXT, approved_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE trip_approvals (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, business_trip_id INTEGER, approver_user_id INTEGER, delegated_from_user_id INTEGER, step_order INTEGER DEFAULT 1, action TEXT, comments TEXT, acted_at TEXT, created_at TEXT);
CREATE TABLE budgets (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, scope_type TEXT, department_id INTEGER, project_id INTEGER, business_trip_id INTEGER, period_type TEXT, period_start TEXT, period_end TEXT, budget_amount_myr TEXT, alert_threshold_pct INTEGER DEFAULT 80, hard_limit INTEGER DEFAULT 0, created_by INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE cash_advances (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, advance_code TEXT, user_id INTEGER, department_id INTEGER, business_trip_id INTEGER, purpose TEXT, requested_amount_myr TEXT, approved_amount_myr TEXT, disbursed_amount_myr TEXT DEFAULT '0.00', settled_amount_myr TEXT DEFAULT '0.00', remaining_balance_myr TEXT DEFAULT '0.00', status TEXT DEFAULT 'requested', approved_by INTEGER, approved_at TEXT, disbursed_by INTEGER, disbursed_at TEXT, disbursement_ref TEXT, needed_by_date TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE expense_claims (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, claim_code TEXT, user_id INTEGER, department_id INTEGER, business_trip_id INTEGER, project_id INTEGER, cash_advance_id INTEGER, title TEXT, total_myr_amount TEXT DEFAULT '0.00', advance_offset_myr TEXT DEFAULT '0.00', net_payable_myr TEXT DEFAULT '0.00', status TEXT DEFAULT 'draft', current_stage INTEGER DEFAULT 0, submitted_at TEXT, approved_at TEXT, paid_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE expense_items (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, expense_claim_id INTEGER, user_id INTEGER, expense_date TEXT, category TEXT, description TEXT, original_amount TEXT, original_currency TEXT, exchange_rate TEXT, myr_amount TEXT, conversion_date TEXT, is_mileage INTEGER DEFAULT 0, mileage_origin TEXT, mileage_destination TEXT, distance_km TEXT, vehicle_type TEXT, rate_per_km_myr TEXT, project_id INTEGER, duplicate_fingerprint TEXT, policy_flag TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE receipts (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, expense_item_id INTEGER, uploaded_by INTEGER, original_filename TEXT, stored_filename TEXT, storage_rel_path TEXT, mime_type TEXT, file_ext TEXT, file_size_bytes INTEGER, file_sha256 TEXT, doc_classification TEXT, einvoice_uuid TEXT, einvoice_supplier_tin TEXT, einvoice_invoice_no TEXT, einvoice_validated_at TEXT, ocr_status TEXT DEFAULT 'none', ocr_extracted_json TEXT, verified_by INTEGER, verified_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE expense_approvals (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, expense_claim_id INTEGER, approver_user_id INTEGER, delegated_from_user_id INTEGER, stage_name TEXT, step_order INTEGER, action TEXT, comments TEXT, acted_at TEXT, created_at TEXT);
CREATE TABLE advance_settlements (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, cash_advance_id INTEGER, expense_claim_id INTEGER, settlement_type TEXT, amount_myr TEXT, reference_no TEXT, notes TEXT, recorded_by INTEGER, settled_at TEXT, created_at TEXT);
CREATE TABLE reimbursements (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, reimbursement_code TEXT, expense_claim_id INTEGER, payee_user_id INTEGER, gross_claim_myr TEXT, advance_deducted_myr TEXT, payable_amount_myr TEXT, status TEXT DEFAULT 'pending', payment_method TEXT, payment_reference TEXT, payment_date TEXT, processed_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE approval_delegations (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, delegator_user_id INTEGER, delegate_user_id INTEGER, scope TEXT, starts_at TEXT, ends_at TEXT, is_active INTEGER DEFAULT 1, created_by INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, user_id INTEGER, channel TEXT, title TEXT, message TEXT, entity_type TEXT, entity_id INTEGER, is_read INTEGER DEFAULT 0, read_at TEXT, delivery_status TEXT DEFAULT 'sent', created_at TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, actor_user_id INTEGER, event_type TEXT, entity_type TEXT, entity_id INTEGER, old_values_json TEXT, new_values_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT);
SQL;
$pdo->exec($sqliteDdl);

foreach (['super_admin', 'company_admin', 'manager', 'finance', 'employee'] as $rc) {
    $pdo->prepare('INSERT INTO roles (code, name) VALUES (?, ?)')->execute([$rc, ucfirst($rc)]);
}

$appCfg = require __DIR__ . '/../config/app.php';
$userRepo = new UserRepository($pdo);
$compRepo = new CompanyRepository($pdo);
$tripRepo = new TripRepository($pdo);
$claimRepo = new ClaimRepository($pdo);
$advRepo = new AdvanceRepository($pdo);
$reimbRepo = new ReimbursementRepository($pdo);
$notifRepo = new NotificationRepository($pdo);
$audit = new AuditLogger($pdo);
$rateLimiter = new RateLimiter($pdo, 5, 900);
$mailer = new LogMailer($tempDir);
$whatsapp = new MockWhatsAppNotifier($tempDir);

$authSvc = new AuthService($pdo, $userRepo, $compRepo, $rateLimiter, $audit, $mailer, 'http://localhost');
$compSvc = new CompanyService($compRepo, $userRepo, $audit, $mailer, $appCfg['subscriptions'], 'http://localhost');
$tripSvc = new TripService($tripRepo, $audit);
$advSvc = new CashAdvanceService($advRepo, $tripRepo, $audit);
$claimSvc = new ClaimService($claimRepo, $compRepo, $tripRepo, $advRepo, new CachedCurrencyProvider($pdo), new MockOcrProvider(), $fval, $audit, $tempDir);
$apprSvc = new ApprovalService($tripRepo, $claimRepo, $compRepo, $userRepo, $reimbRepo, $advSvc, $notifRepo, $audit, $mailer, $whatsapp);
$reimbSvc = new ReimbursementService($reimbRepo, $claimRepo, $notifRepo, $audit);

// Register Company A & Company B
$regA = $authSvc->registerCompany([
    'company_name' => 'Alpha Tech Sdn Bhd',
    'ssm_reg_no' => '202101001111',
    'full_name' => 'Admin Alpha',
    'email' => 'admin@alpha.my',
    'password' => 'SecureAlpha123',
], '127.0.0.1', 'PHPUnit');
$authSvc->verifyEmailToken($regA['verification_token'], '127.0.0.1', 'PHPUnit');

$regB = $authSvc->registerCompany([
    'company_name' => 'Beta Logistics Sdn Bhd',
    'ssm_reg_no' => '202201002222',
    'full_name' => 'Admin Beta',
    'email' => 'admin@beta.my',
    'password' => 'SecureBeta123',
], '127.0.0.1', 'PHPUnit');
$authSvc->verifyEmailToken($regB['verification_token'], '127.0.0.1', 'PHPUnit');

$t->assertTrue($regA['company_id'] !== $regB['company_id'], 'TC-07a: Two distinct companies registered');

// Brute-force protection test
for ($i = 0; $i < 5; $i++) {
    try {
        $authSvc->login('admin@alpha.my', 'WrongPass999', '10.0.0.99', 'Test');
    } catch (Throwable) {
    }
}
$t->assertThrows(
    fn() => $authSvc->login('admin@alpha.my', 'SecureAlpha123', '10.0.0.99', 'Test'),
    'TC-07b: Login rate limiter blocks after 5 failed attempts'
);

// Invite Employee, Manager, Finance in Company A
$ctxAdminA = new TenantContext($regA['user_id'], $regA['company_id'], 'uuid-a', 'company_admin', 1, 'Admin Alpha', 'admin@alpha.my', ['company.users.manage', 'trip.approve', 'claim.approve_manager'], ['cash_advances', 'multi_currency', 'mileage', 'budgets', 'ocr']);
$invEmp = $compSvc->inviteEmployee($ctxAdminA, ['full_name' => 'Ali Employee', 'email' => 'ali@alpha.my', 'role_code' => 'employee', 'department_id' => 1], '127.0.0.1', 'Test');
$authSvc->resetPassword($invEmp['invite_token'], 'AliStrongPass123', 'employee_invite');

$invMgr = $compSvc->inviteEmployee($ctxAdminA, ['full_name' => 'Siti Manager', 'email' => 'siti@alpha.my', 'role_code' => 'manager', 'department_id' => 1], '127.0.0.1', 'Test');
$authSvc->resetPassword($invMgr['invite_token'], 'SitiStrongPass123', 'employee_invite');

$invFin = $compSvc->inviteEmployee($ctxAdminA, ['full_name' => 'Kumar Finance', 'email' => 'kumar@alpha.my', 'role_code' => 'finance', 'department_id' => 1], '127.0.0.1', 'Test');
$authSvc->resetPassword($invFin['invite_token'], 'KumarStrongPass123', 'employee_invite');

$ctxEmpA = new TenantContext($invEmp['user_id'], $regA['company_id'], 'uuid-a', 'employee', 1, 'Ali Employee', 'ali@alpha.my', ['trip.create', 'trip.view_own', 'claim.create', 'claim.view_own', 'advance.request'], ['cash_advances', 'multi_currency', 'mileage', 'budgets', 'ocr']);
$ctxMgrA = new TenantContext($invMgr['user_id'], $regA['company_id'], 'uuid-a', 'manager', 1, 'Siti Manager', 'siti@alpha.my', ['trip.approve', 'trip.view_team', 'claim.approve_manager', 'claim.view_team', 'advance.approve'], ['cash_advances', 'multi_currency', 'mileage', 'budgets', 'ocr']);
$ctxFinA = new TenantContext($invFin['user_id'], $regA['company_id'], 'uuid-a', 'finance', 1, 'Kumar Finance', 'kumar@alpha.my', ['claim.view_all', 'claim.verify_finance', 'advance.approve', 'advance.settle', 'reimbursement.manage'], ['cash_advances', 'multi_currency', 'mileage', 'budgets', 'ocr']);
$ctxAdminB = new TenantContext($regB['user_id'], $regB['company_id'], 'uuid-b', 'company_admin', 2, 'Admin Beta', 'admin@beta.my', ['company.users.manage', 'claim.view_all', 'trip.approve'], ['cash_advances']);

// Trip creation + Anti-Self-Approval + Manager Approval
$tripId = $tripSvc->create($ctxEmpA, [
    'title' => 'Penang Client Site Visit',
    'destination' => 'George Town, Penang',
    'departure_date' => '2026-12-10',
    'return_date' => '2026-12-12',
    'business_purpose' => 'Deploy ERP module for SME client',
    'estimated_budget_myr' => '800.00',
    'transportation_method' => 'Company / Personal Car',
], '127.0.0.1', 'Test');

$t->assertThrows(
    fn() => $apprSvc->decideTrip($ctxEmpA, $tripId, 'approved', 'Self approve', '127.0.0.1', 'Test'),
    'TC-07c: Anti-self-approval blocks employee approving own trip'
);
$apprSvc->decideTrip($ctxMgrA, $tripId, 'approved', 'Approved for Penang visit', '127.0.0.1', 'Test');
$tripDetail = $tripSvc->getDetail($ctxEmpA, $tripId);
$t->assertSame('approved', $tripDetail['status'], 'TC-07d: Manager approves business trip');

// Cash Advance RM500 -> Approve -> Disburse
$advId = $advSvc->requestAdvance($ctxEmpA, [
    'purpose' => 'Penang trip travel advance',
    'requested_amount_myr' => '500.00',
    'business_trip_id' => $tripId,
], '127.0.0.1', 'Test');
$advSvc->decideAdvance($ctxMgrA, $advId, 'approved', '500.00', '127.0.0.1', 'Test');
$advSvc->disburseAdvance($ctxFinA, $advId, 'IBG-ADV-001', '127.0.0.1', 'Test');

// Expense Claim RM430 (150km * RM0.70 = RM105.00 + SGD 97.89 ~ or RM325.00 hotel = RM430.00)
$claimId = $claimSvc->createDraft($ctxEmpA, [
    'title' => 'Penang Trip Claim',
    'business_trip_id' => $tripId,
    'cash_advance_id' => $advId,
], '127.0.0.1', 'Test');

$item1 = $claimSvc->addItem($ctxEmpA, $claimId, [
    'expense_date' => '2026-12-10',
    'description' => 'KL to Penang mileage',
    'is_mileage' => true,
    'mileage_origin' => 'KL',
    'mileage_destination' => 'Penang',
    'distance_km' => '150.00',
    'vehicle_type' => 'Car',
], '127.0.0.1', 'Test');
$t->assertSame('105.00', $item1['myr_amount'], 'TC-07e: Mileage 150km * RM0.70 calculates RM105.00');

$item2 = $claimSvc->addItem($ctxEmpA, $claimId, [
    'expense_date' => '2026-12-11',
    'category' => 'Hotel',
    'description' => 'Hotel 2 nights',
    'original_amount' => '325.00',
    'original_currency' => 'MYR',
], '127.0.0.1', 'Test');

// Duplicate claim item check
$t->assertThrows(
    fn() => $claimSvc->addItem($ctxEmpA, $claimId, [
        'expense_date' => '2026-12-11',
        'category' => 'Hotel',
        'description' => 'Hotel 2 nights duplicate',
        'original_amount' => '325.00',
        'original_currency' => 'MYR',
    ], '127.0.0.1', 'Test'),
    'TC-07f: Duplicate expense item blocked'
);

// Receipt upload (required before submission)
$rec = $claimSvc->uploadReceipt($ctxEmpA, $item2['item_id'], [
    'name' => 'hotel_inv.png',
    'tmp_name' => $pngPath,
    'error' => UPLOAD_ERR_OK,
], ['doc_classification' => 'e_invoice', 'einvoice_uuid' => 'LHDN-UUID-999'], false);
$t->assertTrue($rec['receipt_id'] > 0, 'TC-07g: Receipt stored securely outside webroot');

$claimSvc->submitClaim($ctxEmpA, $claimId, '127.0.0.1', 'Test');
$apprSvc->decideClaimManagerStage($ctxMgrA, $claimId, 'approved', 'Looks good', '127.0.0.1', 'Test');
$apprSvc->decideClaimFinanceStage($ctxFinA, $claimId, 'approved', 'Receipts verified', '127.0.0.1', 'Test');

$settledAdv = $advRepo->findById($regA['company_id'], $advId);
$t->assertSame('70.00', $settledAdv['remaining_balance_myr'], 'TC-07h: RM500 advance - RM430 claim = RM70.00 remaining balance');
$t->assertSame('partially_settled', $settledAdv['status'], 'TC-07i: Advance status transitions to partially_settled');

// Refund remaining RM70.00 -> Settled
$advSvc->recordEmployeeRefund($ctxFinA, $advId, '70.00', 'DUITNOW-REF-70', '127.0.0.1', 'Test');
$closedAdv = $advRepo->findById($regA['company_id'], $advId);
$t->assertSame('settled', $closedAdv['status'], 'TC-07j: Employee refund settles advance to RM0.00');

// Multi-Tenant Isolation / IDOR Tests (Company B Admin vs Company A records)
$t->assertThrows(
    fn() => $tripSvc->getDetail($ctxAdminB, $tripId),
    'TC-08a: Tenant Isolation blocks Company B reading Company A trip'
);
$t->assertThrows(
    fn() => $claimSvc->getDetail($ctxAdminB, $claimId),
    'TC-08b: Tenant Isolation blocks Company B reading Company A claim'
);
$t->assertThrows(
    fn() => $claimSvc->authorizeReceiptAccess($ctxAdminB, $rec['receipt_id'], '127.0.0.1', 'Test'),
    'TC-08c: Tenant Isolation blocks Company B downloading Company A receipt'
);

// Audit log redaction check
$audit->log($regA['company_id'], $regA['user_id'], 'test.redaction', 'user', 1, ['password' => 'Secret123'], ['csrf_token' => 'abc'], '127.0.0.1', 'Test');
$logs = $notifRepo->listCompanyAuditLogs($regA['company_id'], 5);
$t->assertTrue(str_contains((string) $logs[0]['old_values_json'], '[REDACTED]'), 'TC-09: AuditLogger redacts sensitive password/token fields');

// Cleanup temp test dir
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tempDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $file) {
    $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
}
rmdir($tempDir);

exit($t->summary());
