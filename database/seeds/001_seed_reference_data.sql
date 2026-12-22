-- TripClaim MY — Reference Seed Data (Roles, Permissions, Role-Permissions, Initial FX Rates)
-- Safe to re-run (idempotent via INSERT IGNORE / ON DUPLICATE KEY UPDATE).

SET NAMES utf8mb4;

-- 1. System Roles
INSERT INTO roles (code, name, description, is_system) VALUES
('super_admin', 'Super Admin', 'SaaS platform operator managing companies, subscriptions, and platform audit logs.', 1),
('company_admin', 'Company Admin', 'Tenant administrator managing company profile, departments, users, policies, and subscription.', 1),
('manager', 'Manager', 'Department or team manager reviewing trips, claims, cash advances, and team budgets.', 1),
('finance', 'Finance', 'Finance officer verifying receipts, settling cash advances, recording reimbursements, and reporting.', 1),
('employee', 'Employee', 'Standard staff submitting business trips, expense claims, mileage, and cash advance requests.', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description);

-- 2. Granular Permissions
INSERT INTO permissions (code, module, description) VALUES
('platform.companies.manage', 'platform', 'View, activate, or suspend registered companies'),
('platform.subscriptions.manage', 'platform', 'Manage SaaS subscription plans and statuses'),
('platform.audit.view', 'platform', 'View platform-wide audit events'),

('company.profile.manage', 'company', 'Update company profile, SSM, TIN, and settings'),
('company.departments.manage', 'company', 'Create, edit, and deactivate departments'),
('company.projects.manage', 'company', 'Create, edit, and archive projects'),
('company.users.manage', 'company', 'Invite, activate, suspend, and assign roles to employees'),
('company.policies.manage', 'company', 'Configure expense policies, mileage rates, and approval settings'),
('company.budgets.manage', 'company', 'Configure department, project, and trip budgets'),
('company.subscription.view', 'company', 'View and request changes to own company subscription'),

('trip.create', 'trips', 'Create and submit business trip requests'),
('trip.view_own', 'trips', 'View own business trip requests'),
('trip.view_team', 'trips', 'View team/department business trip requests'),
('trip.approve', 'trips', 'Approve, reject, or request revision on team business trips'),

('claim.create', 'claims', 'Create and submit expense claims and mileage items'),
('claim.view_own', 'claims', 'View own expense claims and reimbursement status'),
('claim.view_team', 'claims', 'View department/team expense claims'),
('claim.view_all', 'claims', 'View all company expense claims'),
('claim.approve_manager', 'claims', 'Perform manager-level approval on claims'),
('claim.verify_finance', 'claims', 'Verify receipts, e-Invoice metadata, and claim calculations'),

('advance.request', 'advances', 'Request business cash advances'),
('advance.view_own', 'advances', 'View own cash advances and settlements'),
('advance.approve', 'advances', 'Approve or reject cash advance requests'),
('advance.settle', 'advances', 'Disburse advances and record advance settlements'),

('reimbursement.manage', 'reimbursements', 'Process reimbursements and record payment references'),
('reports.view_team', 'reports', 'View team budget and expense analytics'),
('reports.view_finance', 'reports', 'View and export company financial and payment reports'),
('audit.view_company', 'audit', 'View company-level audit logs')
ON DUPLICATE KEY UPDATE
    module = VALUES(module),
    description = VALUES(description);

-- 3. Role-Permission Mappings
-- Super Admin
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.code = 'super_admin'
  AND p.code IN ('platform.companies.manage', 'platform.subscriptions.manage', 'platform.audit.view');

-- Company Admin
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.code = 'company_admin'
  AND p.code IN (
    'company.profile.manage', 'company.departments.manage', 'company.projects.manage',
    'company.users.manage', 'company.policies.manage', 'company.budgets.manage',
    'company.subscription.view', 'trip.create', 'trip.view_own', 'trip.view_team',
    'trip.approve', 'claim.create', 'claim.view_own', 'claim.view_all',
    'claim.approve_manager', 'advance.request', 'advance.view_own',
    'reports.view_finance', 'audit.view_company'
  );

-- Manager
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.code = 'manager'
  AND p.code IN (
    'trip.create', 'trip.view_own', 'trip.view_team', 'trip.approve',
    'claim.create', 'claim.view_own', 'claim.view_team', 'claim.approve_manager',
    'advance.request', 'advance.view_own', 'advance.approve', 'reports.view_team'
  );

-- Finance
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.code = 'finance'
  AND p.code IN (
    'trip.create', 'trip.view_own',
    'claim.create', 'claim.view_own', 'claim.view_all', 'claim.verify_finance',
    'advance.request', 'advance.view_own', 'advance.approve', 'advance.settle',
    'reimbursement.manage', 'reports.view_finance', 'company.budgets.manage'
  );

-- Employee
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.code = 'employee'
  AND p.code IN (
    'trip.create', 'trip.view_own',
    'claim.create', 'claim.view_own',
    'advance.request', 'advance.view_own'
  );

-- 4. Reference FX Rates (Baseline fallback rates for MYR base)
INSERT INTO currency_rates (base_currency, target_currency, rate_to_myr, rate_date, source) VALUES
('MYR', 'MYR', 1.000000, CURRENT_DATE(), 'system_seed'),
('SGD', 'MYR', 3.320000, CURRENT_DATE(), 'system_seed'),
('USD', 'MYR', 4.450000, CURRENT_DATE(), 'system_seed'),
('THB', 'MYR', 0.129000, CURRENT_DATE(), 'system_seed'),
('JPY', 'MYR', 0.029500, CURRENT_DATE(), 'system_seed'),
('IDR', 'MYR', 0.000280, CURRENT_DATE(), 'system_seed'),
('GBP', 'MYR', 5.650000, CURRENT_DATE(), 'system_seed'),
('EUR', 'MYR', 4.780000, CURRENT_DATE(), 'system_seed')
ON DUPLICATE KEY UPDATE
    rate_to_myr = VALUES(rate_to_myr),
    source = VALUES(source);
