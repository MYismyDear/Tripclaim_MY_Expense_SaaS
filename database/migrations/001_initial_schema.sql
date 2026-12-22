-- TripClaim MY — Initial Normalized Multi-Tenant Schema (MySQL 8.0 / MariaDB 10.6+ Compatible)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. RBAC: Roles
CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. RBAC: Permissions
CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(80) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_permissions_code (code),
    KEY idx_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. RBAC: Role Permissions
CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_role_permissions_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Multi-Tenant Core: Companies
CREATE TABLE IF NOT EXISTS companies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_uuid CHAR(36) NOT NULL,
    name VARCHAR(180) NOT NULL,
    ssm_reg_no VARCHAR(50) NOT NULL,
    tin_no VARCHAR(50) NULL,
    sst_no VARCHAR(50) NULL,
    email VARCHAR(191) NOT NULL,
    phone VARCHAR(30) NULL,
    address VARCHAR(255) NULL,
    state VARCHAR(80) NULL,
    postcode VARCHAR(15) NULL,
    default_currency CHAR(3) NOT NULL DEFAULT 'MYR',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kuala_Lumpur',
    status ENUM('pending', 'active', 'suspended', 'closed') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_companies_uuid (company_uuid),
    UNIQUE KEY uq_companies_ssm (ssm_reg_no),
    KEY idx_companies_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. SaaS Subscriptions
CREATE TABLE IF NOT EXISTS subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    plan_code ENUM('starter', 'business', 'professional') NOT NULL DEFAULT 'starter',
    plan_name VARCHAR(80) NOT NULL,
    monthly_price_myr DECIMAL(10,2) NOT NULL DEFAULT 39.00,
    max_employees INT UNSIGNED NOT NULL DEFAULT 10,
    status ENUM('trial', 'active', 'past_due', 'cancelled', 'expired') NOT NULL DEFAULT 'trial',
    trial_ends_at DATETIME NULL,
    current_period_start DATE NOT NULL,
    current_period_end DATE NOT NULL,
    last_payment_ref VARCHAR(100) NULL,
    last_payment_date DATE NULL,
    billing_notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_subscriptions_company_status (company_id, status),
    KEY idx_subscriptions_period_end (current_period_end),
    CONSTRAINT fk_subscriptions_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Departments (Tenant-Scoped)
CREATE TABLE IF NOT EXISTS departments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(120) NOT NULL,
    manager_user_id BIGINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_company_id (company_id, id),
    UNIQUE KEY uq_departments_company_code (company_id, code),
    KEY idx_departments_active (company_id, is_active, deleted_at),
    CONSTRAINT fk_departments_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Projects (Tenant-Scoped)
CREATE TABLE IF NOT EXISTS projects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(150) NOT NULL,
    client_name VARCHAR(150) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('active', 'completed', 'archived') NOT NULL DEFAULT 'active',
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_projects_company_id (company_id, id),
    UNIQUE KEY uq_projects_company_code (company_id, code),
    KEY idx_projects_status (company_id, status, deleted_at),
    CONSTRAINT fk_projects_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_projects_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Users (company_id NULL only for platform super_admin)
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NULL,
    role_id INT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    manager_user_id BIGINT UNSIGNED NULL,
    employee_code VARCHAR(40) NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(191) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NULL,
    mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
    mfa_secret_enc VARCHAR(255) NULL,
    email_verified_at DATETIME NULL,
    status ENUM('invited', 'active', 'suspended', 'locked') NOT NULL DEFAULT 'invited',
    last_login_at DATETIME NULL,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_company_id (company_id, id),
    UNIQUE KEY uq_users_company_emp_code (company_id, employee_code),
    KEY idx_users_company_status (company_id, status, deleted_at),
    KEY idx_users_role (role_id),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_users_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_users_manager FOREIGN KEY (company_id, manager_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deferred FK: departments.manager_user_id -> users(company_id, id)
ALTER TABLE departments
    ADD CONSTRAINT fk_departments_manager
    FOREIGN KEY (company_id, manager_user_id) REFERENCES users (company_id, id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

-- 9. Authentication Tokens (Email Verification, Password Reset, Employee Invites)
CREATE TABLE IF NOT EXISTS auth_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_type ENUM('email_verification', 'password_reset', 'employee_invite') NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_auth_tokens_hash (token_hash),
    KEY idx_auth_tokens_user_type (user_id, token_type, expires_at),
    CONSTRAINT fk_auth_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Login Attempts (Brute-Force Rate Limiting)
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(191) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    success TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_login_attempts_email (email, attempted_at),
    KEY idx_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Company Expense Policies
CREATE TABLE IF NOT EXISTS expense_policies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    category VARCHAR(60) NOT NULL,
    daily_limit_myr DECIMAL(15,2) NULL,
    per_item_limit_myr DECIMAL(15,2) NULL,
    receipt_required_above_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    max_claim_age_days SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    allow_without_trip TINYINT(1) NOT NULL DEFAULT 1,
    requires_finance_verification TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_policies_company_cat (company_id, category),
    CONSTRAINT fk_expense_policies_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Company Mileage Rates
CREATE TABLE IF NOT EXISTS mileage_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    vehicle_type VARCHAR(50) NOT NULL,
    rate_per_km_myr DECIMAL(8,4) NOT NULL,
    monthly_km_cap DECIMAL(8,2) NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mileage_rates_lookup (company_id, vehicle_type, is_active, effective_from),
    CONSTRAINT fk_mileage_rates_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Currency Exchange Rates (Platform-Wide Daily Cache)
CREATE TABLE IF NOT EXISTS currency_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    base_currency CHAR(3) NOT NULL,
    target_currency CHAR(3) NOT NULL DEFAULT 'MYR',
    rate_to_myr DECIMAL(12,6) NOT NULL,
    rate_date DATE NOT NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'manual',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_currency_rates_pair_date (base_currency, target_currency, rate_date),
    KEY idx_currency_rates_date (rate_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Business Trips
CREATE TABLE IF NOT EXISTS business_trips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    trip_code VARCHAR(40) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    project_id BIGINT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    destination VARCHAR(180) NOT NULL,
    departure_date DATE NOT NULL,
    return_date DATE NOT NULL,
    business_purpose TEXT NOT NULL,
    estimated_budget_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    transportation_method VARCHAR(80) NOT NULL,
    accommodation_requirements TEXT NULL,
    additional_notes TEXT NULL,
    status ENUM('draft', 'submitted', 'under_review', 'revision_requested', 'approved', 'rejected', 'active', 'completed', 'cancelled') NOT NULL DEFAULT 'draft',
    submitted_at DATETIME NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_business_trips_company_id (company_id, id),
    UNIQUE KEY uq_business_trips_code (company_id, trip_code),
    KEY idx_business_trips_user_status (company_id, user_id, status),
    KEY idx_business_trips_dept_dates (company_id, department_id, departure_date, return_date),
    CONSTRAINT fk_trips_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trips_user FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trips_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trips_project FOREIGN KEY (company_id, project_id) REFERENCES projects (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Trip Approvals History
CREATE TABLE IF NOT EXISTS trip_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    business_trip_id BIGINT UNSIGNED NOT NULL,
    approver_user_id BIGINT UNSIGNED NOT NULL,
    delegated_from_user_id BIGINT UNSIGNED NULL,
    step_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
    action ENUM('approved', 'rejected', 'revision_requested') NOT NULL,
    comments TEXT NULL,
    acted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_trip_approvals_trip (company_id, business_trip_id, step_order),
    CONSTRAINT fk_trip_approvals_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trip_approvals_trip FOREIGN KEY (company_id, business_trip_id) REFERENCES business_trips (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trip_approvals_approver FOREIGN KEY (company_id, approver_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_trip_approvals_delegator FOREIGN KEY (company_id, delegated_from_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Budgets (Department, Project, or Business Trip)
CREATE TABLE IF NOT EXISTS budgets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    scope_type ENUM('department', 'project', 'trip') NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    project_id BIGINT UNSIGNED NULL,
    business_trip_id BIGINT UNSIGNED NULL,
    period_type ENUM('monthly', 'quarterly', 'annual', 'trip') NOT NULL DEFAULT 'monthly',
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    budget_amount_myr DECIMAL(15,2) NOT NULL,
    alert_threshold_pct TINYINT UNSIGNED NOT NULL DEFAULT 80,
    hard_limit TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_budgets_lookup (company_id, scope_type, period_start, period_end),
    CONSTRAINT fk_budgets_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_project FOREIGN KEY (company_id, project_id) REFERENCES projects (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_trip FOREIGN KEY (company_id, business_trip_id) REFERENCES business_trips (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_creator FOREIGN KEY (company_id, created_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Cash Advances
CREATE TABLE IF NOT EXISTS cash_advances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    advance_code VARCHAR(40) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    business_trip_id BIGINT UNSIGNED NULL,
    purpose VARCHAR(255) NOT NULL,
    requested_amount_myr DECIMAL(15,2) NOT NULL,
    approved_amount_myr DECIMAL(15,2) NULL,
    disbursed_amount_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    settled_amount_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    remaining_balance_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM('requested', 'approved', 'rejected', 'disbursed', 'partially_settled', 'settled') NOT NULL DEFAULT 'requested',
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    disbursed_by BIGINT UNSIGNED NULL,
    disbursed_at DATETIME NULL,
    disbursement_ref VARCHAR(100) NULL,
    needed_by_date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_advances_company_id (company_id, id),
    UNIQUE KEY uq_cash_advances_code (company_id, advance_code),
    KEY idx_cash_advances_user_status (company_id, user_id, status),
    CONSTRAINT fk_advances_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_advances_user FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_advances_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_advances_trip FOREIGN KEY (company_id, business_trip_id) REFERENCES business_trips (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_advances_approver FOREIGN KEY (company_id, approved_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_advances_disburser FOREIGN KEY (company_id, disbursed_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Expense Claims (Header)
CREATE TABLE IF NOT EXISTS expense_claims (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    claim_code VARCHAR(40) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    business_trip_id BIGINT UNSIGNED NULL,
    project_id BIGINT UNSIGNED NULL,
    cash_advance_id BIGINT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    total_myr_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    advance_offset_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    net_payable_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft', 'submitted', 'under_review', 'revision_requested', 'manager_approved', 'finance_verified', 'approved', 'rejected', 'processing', 'paid') NOT NULL DEFAULT 'draft',
    current_stage TINYINT UNSIGNED NOT NULL DEFAULT 0,
    submitted_at DATETIME NULL,
    approved_at DATETIME NULL,
    paid_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_claims_company_id (company_id, id),
    UNIQUE KEY uq_expense_claims_code (company_id, claim_code),
    KEY idx_expense_claims_user_status (company_id, user_id, status),
    KEY idx_expense_claims_dept_status (company_id, department_id, status),
    CONSTRAINT fk_claims_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_claims_user FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_claims_dept FOREIGN KEY (company_id, department_id) REFERENCES departments (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_claims_trip FOREIGN KEY (company_id, business_trip_id) REFERENCES business_trips (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_claims_project FOREIGN KEY (company_id, project_id) REFERENCES projects (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_claims_advance FOREIGN KEY (company_id, cash_advance_id) REFERENCES cash_advances (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Expense Items (Line Items + Multi-Currency + Mileage + Duplicate Protection)
CREATE TABLE IF NOT EXISTS expense_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    expense_claim_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    expense_date DATE NOT NULL,
    category ENUM(
        'Petrol',
        'Toll',
        'Parking',
        'Hotel',
        'Meals',
        'Public Transportation',
        'Flight Tickets',
        'Grab / Taxi',
        'Client Entertainment',
        'Office Supplies',
        'Medical Expenses',
        'Other Expenses'
    ) NOT NULL,
    description VARCHAR(255) NOT NULL,
    original_amount DECIMAL(15,2) NOT NULL,
    original_currency CHAR(3) NOT NULL DEFAULT 'MYR',
    exchange_rate DECIMAL(12,6) NOT NULL DEFAULT 1.000000,
    myr_amount DECIMAL(15,2) NOT NULL,
    conversion_date DATE NOT NULL,
    is_mileage TINYINT(1) NOT NULL DEFAULT 0,
    mileage_origin VARCHAR(150) NULL,
    mileage_destination VARCHAR(150) NULL,
    distance_km DECIMAL(8,2) NULL,
    vehicle_type VARCHAR(50) NULL,
    rate_per_km_myr DECIMAL(8,4) NULL,
    project_id BIGINT UNSIGNED NULL,
    duplicate_fingerprint CHAR(64) NOT NULL,
    policy_flag VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_items_company_id (company_id, id),
    KEY idx_expense_items_claim (company_id, expense_claim_id),
    KEY idx_expense_items_dup (company_id, duplicate_fingerprint),
    KEY idx_expense_items_date_cat (company_id, expense_date, category),
    CONSTRAINT fk_items_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_items_claim FOREIGN KEY (company_id, expense_claim_id) REFERENCES expense_claims (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_items_user FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_items_project FOREIGN KEY (company_id, project_id) REFERENCES projects (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Receipts & e-Invoice Supporting Documents
CREATE TABLE IF NOT EXISTS receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    expense_item_id BIGINT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(100) NOT NULL,
    storage_rel_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_ext VARCHAR(10) NOT NULL,
    file_size_bytes INT UNSIGNED NOT NULL,
    file_sha256 CHAR(64) NOT NULL,
    doc_classification ENUM('receipt', 'tax_invoice', 'e_invoice', 'boarding_pass', 'mileage_proof', 'other') NOT NULL DEFAULT 'receipt',
    einvoice_uuid VARCHAR(100) NULL,
    einvoice_supplier_tin VARCHAR(50) NULL,
    einvoice_invoice_no VARCHAR(100) NULL,
    einvoice_validated_at DATETIME NULL,
    ocr_status ENUM('none', 'pending', 'completed', 'failed') NOT NULL DEFAULT 'none',
    ocr_extracted_json TEXT NULL,
    verified_by BIGINT UNSIGNED NULL,
    verified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_receipts_stored (stored_filename),
    KEY idx_receipts_item (company_id, expense_item_id),
    KEY idx_receipts_sha256 (company_id, file_sha256),
    CONSTRAINT fk_receipts_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_receipts_item FOREIGN KEY (company_id, expense_item_id) REFERENCES expense_items (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_receipts_uploader FOREIGN KEY (company_id, uploaded_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_receipts_verifier FOREIGN KEY (company_id, verified_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Expense Approval History
CREATE TABLE IF NOT EXISTS expense_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    expense_claim_id BIGINT UNSIGNED NOT NULL,
    approver_user_id BIGINT UNSIGNED NOT NULL,
    delegated_from_user_id BIGINT UNSIGNED NULL,
    stage_name VARCHAR(50) NOT NULL,
    step_order TINYINT UNSIGNED NOT NULL,
    action ENUM('approved', 'rejected', 'revision_requested', 'verified') NOT NULL,
    comments TEXT NULL,
    acted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_expense_approvals_claim (company_id, expense_claim_id, step_order),
    CONSTRAINT fk_exp_approvals_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_exp_approvals_claim FOREIGN KEY (company_id, expense_claim_id) REFERENCES expense_claims (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_exp_approvals_approver FOREIGN KEY (company_id, approver_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_exp_approvals_delegator FOREIGN KEY (company_id, delegated_from_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Cash Advance Settlements
CREATE TABLE IF NOT EXISTS advance_settlements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    cash_advance_id BIGINT UNSIGNED NOT NULL,
    expense_claim_id BIGINT UNSIGNED NULL,
    settlement_type ENUM('expense_offset', 'employee_refund', 'additional_reimbursement') NOT NULL,
    amount_myr DECIMAL(15,2) NOT NULL,
    reference_no VARCHAR(100) NULL,
    notes VARCHAR(255) NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    settled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_adv_settlements_adv (company_id, cash_advance_id),
    KEY idx_adv_settlements_claim (company_id, expense_claim_id),
    CONSTRAINT fk_adv_settle_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_adv_settle_adv FOREIGN KEY (company_id, cash_advance_id) REFERENCES cash_advances (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_adv_settle_claim FOREIGN KEY (company_id, expense_claim_id) REFERENCES expense_claims (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_adv_settle_recorder FOREIGN KEY (company_id, recorded_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Reimbursements & Payment Tracking
CREATE TABLE IF NOT EXISTS reimbursements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    reimbursement_code VARCHAR(40) NOT NULL,
    expense_claim_id BIGINT UNSIGNED NOT NULL,
    payee_user_id BIGINT UNSIGNED NOT NULL,
    gross_claim_myr DECIMAL(15,2) NOT NULL,
    advance_deducted_myr DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    payable_amount_myr DECIMAL(15,2) NOT NULL,
    status ENUM('pending', 'under_review', 'approved', 'rejected', 'processing', 'paid') NOT NULL DEFAULT 'pending',
    payment_method ENUM('bank_transfer_manual', 'duitnow_manual', 'cheque', 'cash', 'offset_only') NOT NULL DEFAULT 'bank_transfer_manual',
    payment_reference VARCHAR(120) NULL,
    payment_date DATE NULL,
    processed_by BIGINT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reimbursements_code (company_id, reimbursement_code),
    UNIQUE KEY uq_reimbursements_claim (company_id, expense_claim_id),
    KEY idx_reimbursements_status (company_id, status, payment_date),
    CONSTRAINT fk_reimb_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reimb_claim FOREIGN KEY (company_id, expense_claim_id) REFERENCES expense_claims (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reimb_payee FOREIGN KEY (company_id, payee_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reimb_processor FOREIGN KEY (company_id, processed_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. Authorized Approval Delegations
CREATE TABLE IF NOT EXISTS approval_delegations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    delegator_user_id BIGINT UNSIGNED NOT NULL,
    delegate_user_id BIGINT UNSIGNED NOT NULL,
    scope ENUM('all', 'trips', 'claims', 'advances') NOT NULL DEFAULT 'all',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_delegations_active (company_id, delegate_user_id, is_active, starts_at, ends_at),
    CONSTRAINT fk_delegations_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_delegations_delegator FOREIGN KEY (company_id, delegator_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_delegations_delegate FOREIGN KEY (company_id, delegate_user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_delegations_creator FOREIGN KEY (company_id, created_by) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. Notifications (In-App, Email, WhatsApp)
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    channel ENUM('in_app', 'email', 'whatsapp') NOT NULL DEFAULT 'in_app',
    title VARCHAR(180) NOT NULL,
    message TEXT NOT NULL,
    entity_type VARCHAR(50) NULL,
    entity_id BIGINT UNSIGNED NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NULL,
    delivery_status ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'sent',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_inbox (company_id, user_id, channel, is_read, created_at),
    CONSTRAINT fk_notifications_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_notifications_user FOREIGN KEY (company_id, user_id) REFERENCES users (company_id, id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. Immutable Audit Logs (company_id NULL allowed for platform-level events)
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    entity_type VARCHAR(60) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    old_values_json TEXT NULL,
    new_values_json TEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_company_time (company_id, created_at),
    KEY idx_audit_actor_time (actor_user_id, created_at),
    KEY idx_audit_event_time (event_type, created_at),
    CONSTRAINT fk_audit_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
