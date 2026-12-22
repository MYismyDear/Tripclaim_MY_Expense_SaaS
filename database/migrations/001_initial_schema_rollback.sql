-- TripClaim MY — Rollback Script for 001_initial_schema.sql
-- Drops all tables in safe reverse dependency order.

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS approval_delegations;
DROP TABLE IF EXISTS reimbursements;
DROP TABLE IF EXISTS advance_settlements;
DROP TABLE IF EXISTS expense_approvals;
DROP TABLE IF EXISTS receipts;
DROP TABLE IF EXISTS expense_items;
DROP TABLE IF EXISTS expense_claims;
DROP TABLE IF EXISTS cash_advances;
DROP TABLE IF EXISTS budgets;
DROP TABLE IF EXISTS trip_approvals;
DROP TABLE IF EXISTS business_trips;
DROP TABLE IF EXISTS currency_rates;
DROP TABLE IF EXISTS mileage_rates;
DROP TABLE IF EXISTS expense_policies;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS auth_tokens;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS companies;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;
