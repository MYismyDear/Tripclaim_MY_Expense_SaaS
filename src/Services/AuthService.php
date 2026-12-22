<?php

declare(strict_types=1);

namespace TripClaim\Services;

use PDO;
use RuntimeException;
use TripClaim\Core\Database;
use TripClaim\Integrations\MailerInterface;
use TripClaim\Repositories\CompanyRepository;
use TripClaim\Repositories\UserRepository;
use TripClaim\Security\AuditLogger;
use TripClaim\Security\PasswordHasher;
use TripClaim\Security\RateLimiter;
use TripClaim\Security\SessionManager;
use TripClaim\Security\Validator;

final class AuthService
{
    private PDO $pdo;
    private UserRepository $users;
    private CompanyRepository $companies;
    private RateLimiter $rateLimiter;
    private AuditLogger $audit;
    private MailerInterface $mailer;
    private string $appUrl;

    public function __construct(
        PDO $pdo,
        UserRepository $users,
        CompanyRepository $companies,
        RateLimiter $rateLimiter,
        AuditLogger $audit,
        MailerInterface $mailer,
        string $appUrl
    ) {
        $this->pdo = $pdo;
        $this->users = $users;
        $this->companies = $companies;
        $this->rateLimiter = $rateLimiter;
        $this->audit = $audit;
        $this->mailer = $mailer;
        $this->appUrl = rtrim($appUrl, '/');
    }

    /**
     * Registers a new Malaysian SME company, initial Company Admin user, trial subscription, and default policies.
     *
     * @param array<string, mixed> $input
     * @return array{company_id: int, user_id: int, verification_token: string}
     */
    public function registerCompany(array $input, string $ip, string $ua): array
    {
        $companyName = Validator::requiredString($input['company_name'] ?? null, 2, 180);
        $ssmRegNo = Validator::requiredString($input['ssm_reg_no'] ?? null, 4, 50);
        $tinNo = Validator::optionalString($input['tin_no'] ?? null, 50);
        $fullName = Validator::requiredString($input['full_name'] ?? null, 2, 150);
        $email = Validator::email($input['email'] ?? null);
        $password = Validator::strongPassword($input['password'] ?? null);
        $phone = Validator::optionalString($input['phone'] ?? null, 30);

        if ($companyName === null || $ssmRegNo === null || $fullName === null || $email === null) {
            throw new RuntimeException('Please provide valid company name, SSM registration number, full name, and email.');
        }
        if ($password === null) {
            throw new RuntimeException('Password must be 10-128 characters with uppercase, lowercase, and numeric characters.');
        }
        if ($this->users->findByEmail($email) !== null) {
            throw new RuntimeException('Registration could not be completed with the provided email.');
        }

        $adminRoleId = $this->users->findRoleIdByCode('company_admin');
        if ($adminRoleId === null) {
            throw new RuntimeException('System roles are not seeded.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $uuid = $this->generateUuidV4();
        $passwordHash = PasswordHasher::hash($password);

        $result = Database::transaction(function () use (
            $uuid,
            $companyName,
            $ssmRegNo,
            $tinNo,
            $email,
            $phone,
            $adminRoleId,
            $fullName,
            $passwordHash,
            $tokenHash,
            $ip,
            $ua
        ): array {
            $companyId = $this->companies->create([
                'company_uuid' => $uuid,
                'name' => $companyName,
                'ssm_reg_no' => $ssmRegNo,
                'tin_no' => $tinNo,
                'email' => $email,
                'phone' => $phone,
                'default_currency' => 'MYR',
                'timezone' => 'Asia/Kuala_Lumpur',
                'status' => 'active',
            ]);

            $today = gmdate('Y-m-d');
            $trialEnd = gmdate('Y-m-d H:i:s', time() + 14 * 86400);
            $periodEnd = gmdate('Y-m-d', time() + 14 * 86400);
            $this->companies->createSubscription($companyId, [
                'plan_code' => 'business',
                'plan_name' => 'Business (14-Day Trial)',
                'monthly_price_myr' => '89.00',
                'max_employees' => 30,
                'status' => 'trial',
                'trial_ends_at' => $trialEnd,
                'current_period_start' => $today,
                'current_period_end' => $periodEnd,
            ]);

            $deptId = $this->companies->createDepartment($companyId, 'HQ', 'Headquarters');

            $userId = $this->users->create([
                'company_id' => $companyId,
                'role_id' => $adminRoleId,
                'department_id' => $deptId,
                'employee_code' => 'EMP-001',
                'full_name' => $fullName,
                'email' => $email,
                'password_hash' => $passwordHash,
                'phone' => $phone,
                'status' => 'invited',
            ]);

            // Default Malaysian SME expense policies & mileage rates
            foreach (['Petrol', 'Toll', 'Parking', 'Hotel', 'Meals', 'Public Transportation', 'Flight Tickets', 'Grab / Taxi', 'Client Entertainment', 'Office Supplies', 'Medical Expenses', 'Other Expenses'] as $cat) {
                $this->companies->upsertExpensePolicy($companyId, $cat, null, null, '0.00', 60);
            }
            $this->companies->createMileageRate($companyId, 'Car', '0.7000', $today);
            $this->companies->createMileageRate($companyId, 'Motorcycle', '0.4000', $today);

            $this->users->storeAuthToken(
                $userId,
                'email_verification',
                $tokenHash,
                gmdate('Y-m-d H:i:s', time() + 86400)
            );

            $this->audit->log($companyId, $userId, 'company.registered', 'company', $companyId, null, [
                'company_name' => $companyName,
                'ssm_reg_no' => $ssmRegNo,
            ], $ip, $ua);

            return ['company_id' => $companyId, 'user_id' => $userId];
        });

        $verifyLink = $this->appUrl . '/verify-email?token=' . $rawToken;
        $this->mailer->send(
            $email,
            'Verify your TripClaim MY account',
            "Welcome to TripClaim MY, {$fullName}.\nPlease verify your email: {$verifyLink}\nThis link expires in 24 hours."
        );

        return [
            'company_id' => $result['company_id'],
            'user_id' => $result['user_id'],
            'verification_token' => $rawToken,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function login(string $emailRaw, string $password, string $ip, string $ua): array
    {
        $email = Validator::email($emailRaw);
        if ($email === null || $password === '') {
            throw new RuntimeException('Invalid email or password.');
        }

        if ($this->rateLimiter->isLoginBlocked($email, $ip)) {
            $this->audit->log(null, null, 'auth.login_rate_limited', 'user', null, null, ['email' => $email], $ip, $ua);
            throw new RuntimeException('Too many failed login attempts. Please wait 15 minutes and try again.');
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !PasswordHasher::verify($password, (string) $user['password_hash'])) {
            $this->rateLimiter->recordLoginAttempt($email, $ip, false);
            $this->audit->log(
                $user !== null && $user['company_id'] !== null ? (int) $user['company_id'] : null,
                $user !== null ? (int) $user['id'] : null,
                'auth.login_failed',
                'user',
                $user !== null ? (int) $user['id'] : null,
                null,
                ['email' => $email],
                $ip,
                $ua
            );
            throw new RuntimeException('Invalid email or password.');
        }

        if (($user['status'] ?? '') !== 'active') {
            $this->rateLimiter->recordLoginAttempt($email, $ip, false);
            throw new RuntimeException('Account is not active or pending email verification.');
        }

        $companyId = $user['company_id'] !== null ? (int) $user['company_id'] : null;
        if ($companyId !== null && ($user['company_status'] ?? '') !== 'active') {
            throw new RuntimeException('Company account is suspended or inactive.');
        }

        $userId = (int) $user['id'];
        if (PasswordHasher::needsRehash((string) $user['password_hash'])) {
            $this->users->updatePassword($userId, PasswordHasher::hash($password));
        }

        $this->rateLimiter->recordLoginAttempt($email, $ip, true);
        $this->users->updateLastLogin($userId);

        SessionManager::establishAuthenticatedSession($userId, $companyId, (string) $user['role_code']);

        $this->audit->log($companyId, $userId, 'auth.login_success', 'user', $userId, null, [
            'role' => $user['role_code'],
        ], $ip, $ua);

        return $user;
    }

    public function verifyEmailToken(string $rawToken, string $ip, string $ua): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new RuntimeException('Invalid verification token.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = $this->users->findValidAuthToken('email_verification', $tokenHash);
        if ($record === null) {
            throw new RuntimeException('Verification link is invalid or has expired.');
        }

        $userId = (int) $record['user_id'];
        Database::transaction(function () use ($record, $userId, $ip, $ua): void {
            $this->users->markAuthTokenUsed((int) $record['id']);
            $this->users->activateVerifiedUser($userId);
            $this->audit->log(null, $userId, 'auth.email_verified', 'user', $userId, null, null, $ip, $ua);
        });
    }

    public function requestPasswordReset(string $emailRaw, string $ip, string $ua): ?string
    {
        $email = Validator::email($emailRaw);
        if ($email === null) {
            return null;
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || ($user['status'] ?? '') === 'suspended') {
            return null;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $userId = (int) $user['id'];
        $companyId = $user['company_id'] !== null ? (int) $user['company_id'] : null;

        $this->users->storeAuthToken($userId, 'password_reset', $tokenHash, gmdate('Y-m-d H:i:s', time() + 3600));
        $this->audit->log($companyId, $userId, 'auth.password_reset_requested', 'user', $userId, null, null, $ip, $ua);

        $resetUrl = $this->appUrl . '/reset-password?token=' . $rawToken;
        $this->mailer->send(
            $email,
            'TripClaim MY Password Reset',
            "A password reset was requested for your account.\nReset link (expires in 1 hour): {$resetUrl}"
        );

        return $rawToken;
    }

    public function resetPassword(string $rawToken, string $newPassword, string $tokenType = 'password_reset', string $ip = '127.0.0.1', string $ua = ''): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new RuntimeException('Invalid token.');
        }

        $validPassword = Validator::strongPassword($newPassword);
        if ($validPassword === null) {
            throw new RuntimeException('Password must be 10-128 characters with uppercase, lowercase, and numeric characters.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = $this->users->findValidAuthToken($tokenType, $tokenHash);
        if ($record === null) {
            throw new RuntimeException('Token is invalid or has expired.');
        }

        $userId = (int) $record['user_id'];
        $newHash = PasswordHasher::hash($validPassword);

        Database::transaction(function () use ($record, $userId, $newHash, $tokenType, $ip, $ua): void {
            $this->users->markAuthTokenUsed((int) $record['id']);
            $this->users->updatePassword($userId, $newHash);
            if ($tokenType === 'employee_invite') {
                $this->users->activateVerifiedUser($userId);
            }
            $this->audit->log(null, $userId, 'auth.password_changed', 'user', $userId, null, ['via' => $tokenType], $ip, $ua);
        });
    }

    private function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
