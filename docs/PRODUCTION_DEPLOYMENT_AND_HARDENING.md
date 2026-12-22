# TripClaim MY — Production Deployment & Hardening Guide (Phase 8)

## 1. Apache HTTP Server Hardening
1. Set `DocumentRoot` strictly to `.../TripClaim_MY/public` so `src/`, `config/`, `database/`, `storage/`, and `.env` are **unreachable via HTTP**.
2. Use the provided [apache-tripclaim.conf](file:///c:/Users/Admin/Downloads/TripClaim_MY/deploy/apache-tripclaim.conf) template:
   - `ServerTokens Prod` and `ServerSignature Off`
   - `TraceEnable Off`
   - `LimitRequestBody 6291456` (6 MB cap aligned with 5 MB receipt limit)
   - TLS 1.2 / 1.3 only with strong AEAD ciphers (`ECDHE-ECDSA-AES128-GCM-SHA256`, `ECDHE-RSA-AES256-GCM-SHA384`).
3. Set `expose_php = Off`, `display_errors = Off`, `log_errors = On` in production `php.ini`.

## 2. Environment & Secrets Configuration (`.env`)
- Copy `.env.example` to `.env` outside `public/` with strict permissions (`chmod 600` on Linux, restricted ACLs on Windows).
- Set:
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `COOKIE_SECURE=true`
  - `COOKIE_SAMESITE=Lax`
  - `APP_KEY` to a freshly generated 64-hex random string (`php -r "echo bin2hex(random_bytes(32));"`).

## 3. Least-Privilege Database Hardening
1. Run migrations (`php database/migrate.php up` and `seed`) using an admin/migration DB user.
2. Configure `.env` for the runtime web app using a dedicated least-privilege MySQL user:
   ```sql
   CREATE USER 'tripclaim_app'@'127.0.0.1' IDENTIFIED BY 'STRONG_RANDOM_PASSWORD';
   GRANT SELECT, INSERT, UPDATE, DELETE ON tripclaim_my.* TO 'tripclaim_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```
3. Disable remote root login and enforce TLS for DB connections if DB runs on a separate host.

## 4. Backup & Restore Strategy (PDPA & Financial Compliance)
- Run automated daily encrypted backups using `deploy/backup_db.ps1` (Windows Task Scheduler) or `mysqldump --single-transaction` + `gpg` on Linux.
- Back up both the MySQL database and `storage/receipts/` on the same schedule.
- **Test restoration monthly** onto an isolated staging instance and verify record counts + SHA-256 receipt integrity.
- Define PDPA retention schedule (e.g., 7 years for Malaysian tax/financial records per LHDN requirements; anonymize deactivated non-financial user metadata upon retention expiry).

## 5. Monitoring & Alerting
- Monitor `storage/logs/` and Apache error logs for:
  - Spikes in `auth.login_rate_limited` and `403` CSRF/RBAC failures.
  - Unexpected `500` errors or failed DB connections.
  - Disk usage growth in `storage/receipts/` and backup completion status.
