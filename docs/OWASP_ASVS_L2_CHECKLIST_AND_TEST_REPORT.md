# TripClaim MY — OWASP ASVS Level 2 Security Checklist & Test Report

## 1. Automated Verification Summary

Run the automated functional, financial, security, and multi-tenant isolation suite:
```bash
php tests/run_tests.php
```

### Automated Test Case Matrix

| Test ID | Category | Test Description | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-01** | Authentication | `PasswordHasher::hash()` & `verify()` (Argon2id preferred) | Valid password verifies; invalid rejected | Verified via `run_tests.php` |
| **TC-02** | CSRF | Token entropy (64 hex chars), `hash_equals()`, `CsrfMiddleware` | Missing/tampered token returns HTTP `403` | Verified via `run_tests.php` |
| **TC-03** | Security Headers | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, nonced CSP, HTTPS-only HSTS | Headers enforced; zero `unsafe-inline` / `unsafe-eval` | Verified via `run_tests.php` |
| **TC-04** | Financial Math | `bcmath` exact decimal calculations (Mileage `150*0.70`, FX `100*3.32`, Advance `500-430`) | Exact `105.00`, `332.00`, `70.00` without float drift | Verified via `run_tests.php` |
| **TC-05** | Export Security | `CsvExporter` formula injection neutralization & `PdfExporter` binary output | Leading `=,+,-,@` prefixed with `'`; valid `%PDF-1.4` | Verified via `run_tests.php` |
| **TC-06** | File Upload | Extension allowlist, `finfo` MIME, magic bytes, path traversal prevention | `.php` & polyglot rejected; `../` blocked | Verified via `run_tests.php` |
| **TC-07** | Core Workflows | Dual-company registration, login rate-limiting (5 attempts), anti-self-approval, mileage, duplicate item block, receipt upload, RM500/RM430 advance reconciliation & refund | All workflow transitions & balances accurate | Verified via `run_tests.php` |
| **TC-08** | Tenant Isolation | Company B Admin attempting to read Company A trip, claim, or receipt | All cross-tenant accesses throw `Forbidden` / `404` | Verified via `run_tests.php` |
| **TC-09** | Audit Redaction | `AuditLogger` storing sensitive keys (`password`, `csrf_token`) | Values replaced with `[REDACTED]` | Verified via `run_tests.php` |

---

## 2. Manual & DAST Security Testing Guide (Staging Only)

> [!CAUTION]
> Run active OWASP ZAP or Burp Suite scans **only** against authorized local or staging environments—never against production or third-party hosts.

1. **OWASP ZAP Baseline / Active Scan:**
   - Import authenticated session cookie (`tripclaim_sid`) + `X-CSRF-Token` replacer rule in ZAP.
   - Verify zero High/Medium alerts for SQLi, Reflected/Stored XSS, Path Traversal, or Missing Security Headers.
2. **Burp Suite IDOR & Privilege Escalation Checks:**
   - Replay `GET /api/claims/{id}`, `GET /api/receipts/{id}/download`, `POST /api/claims/{id}/manager-decide` across:
     - Employee of Company A vs Employee of Company B (Cross-Tenant IDOR).
     - Employee attempting Finance payment update (`POST /api/reimbursements/{id}/payment`) -> Expected `403 Forbidden`.
     - Manager approving own claim -> Expected `400/403 Self-approval is strictly prohibited`.
     - Tampered `company_id` or `user_id` injected in JSON body -> Expected ignored (session `TenantContext` enforced).
3. **Static Analysis & Dependency Hygiene:**
   - Run `php -l` across all `.php` files.
   - If Composer is installed for dev tooling (`phpstan/phpstan`, `phpunit/phpunit`), run `vendor/bin/phpstan analyse` and `composer audit`.

## 3. Known Residual Risks & Limitations
- **ClamAV Antivirus Scanning:** `FileUploadValidator` enforces extension, `finfo` MIME, and magic bytes, but does not invoke an external antivirus daemon by default; integrate `clamdscan` in Phase 8 Linux/Windows staging if processing untrusted public uploads at scale.
- **Database Row-Level Security (RLS):** MySQL 8.0 / MariaDB lack PostgreSQL-style native RLS policies; tenant isolation relies on `TenantContext` + mandatory `company_id` parameters in `Repositories/` + composite foreign keys.
- **External APIs (OCR / FX / WhatsApp):** Local drivers are mock/cached implementations; production keys must be stored in `.env` and scoped with least privilege.
