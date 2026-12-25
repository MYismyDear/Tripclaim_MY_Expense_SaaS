# TripClaim MY — Business Travel & Expense Management SaaS (Malaysian SMEs)

[English Guide](#english-guide) | [中文运行与配置指南](#中文运行与配置指南)

---
<img width="740" height="487" alt="image" src="https://github.com/user-attachments/assets/2a747e75-3602-4b96-8c3c-e9f1dd34c004" />
---


<a id="english-guide"></a>
## English Guide

### 1. Prerequisites & Required Setup
Before running **TripClaim MY**, make sure your environment has:
1. **PHP 8.2+** with required extensions enabled (`pdo_mysql`, `bcmath`, `fileinfo`, `mbstring`, `openssl`, `session`, `json`).
   - Optional for running the automated test suite without MySQL: `pdo_sqlite`.
2. **MySQL 8.0+** or **MariaDB 10.6+** (e.g., via XAMPP, Laragon, Docker, or native installation).
3. **Web Server** (choose one):
   - **Option A (Quick Local Dev):** PHP built-in development server (`php -S`).
   - **Option B (Apache / XAMPP / Laragon):** Apache with `mod_rewrite` enabled (`public/.htaccess`).
4. **Writable Storage Directory:** Ensure `storage/` (outside `public/`) is writable by PHP for uploaded receipts, `storage/logs/mail.log`, and `storage/logs/whatsapp.log`.

---

### 1.5 Quickest Start with Docker Compose (Recommended)
If you have **Docker Desktop / Docker Engine + Compose**:
1. Copy `.env.example` to `.env` and set strong random passwords for `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, and `APP_KEY` (with `DB_HOST=db` and `APP_URL=http://localhost:8088`).
2. Build and start the PHP 8.2 Apache + MySQL 8.0 stack:
   ```bash
   docker compose up -d --build
   ```
3. The entrypoint automatically initializes all 26 MySQL tables and seeds roles, permissions, and baseline FX rates.
4. Open `http://localhost:8088` in your browser.
5. Check local verification emails in the container:
   ```bash
   docker exec tripclaim_app cat /var/www/html/storage/logs/mail.log
   ```

#### Pre-Seeded Local Docker Demo Accounts (`Demo Tech SME Sdn Bhd`, Professional Plan)
> **Security Note:** These accounts were generated strictly for your local Docker environment (`http://localhost:8088`). Delete them or rotate passwords before any staging or production deployment.

| Role | Email | Password | Scope |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `superadmin@tripclaim.my` | `TcMY!D6e2f14756` | Platform-wide companies, subscriptions & audit logs |
| **Company Admin** | `admin@demo.my` | `TcMY!62ed4ab627` | Company profile (SSM/TIN), departments, users, policies, subscription |
| **Manager** | `manager@demo.my` | `TcMY!Ceb7c75e96` | Sales & Business Dev dept approvals & team budgets |
| **Finance** | `finance@demo.my` | `TcMY!955623c777` | Receipt verification, advance settlements, reimbursements, CSV/PDF reports |
| **Employee** | `employee@demo.my` | `TcMY!3d14ca6369` | Submit trips, multi-currency & mileage claims, receipt uploads, advances |

---

### 2. Step-by-Step Setup & Running Locally (Without Docker)

#### Step 1: Create the Database
Create a MySQL/MariaDB database using `utf8mb4`:
```sql
CREATE DATABASE tripclaim_my CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
*(Optional least-privilege runtime user for production/staging — see [docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md](docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md)).*

#### Step 2: Configure Environment Variables (`.env`)
Copy `.env.example` to `.env` in the project root (`TripClaim_MY/.env`):
- **Windows PowerShell:**
  ```powershell
  Copy-Item .env.example .env
  ```
- **Linux / macOS:**
  ```bash
  cp .env.example .env
  ```

Edit `.env` with your database credentials and matching `APP_URL`:
- **If using PHP Built-in Server (`http://127.0.0.1:8088`):**
  ```env
  APP_URL=http://127.0.0.1:8088
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=tripclaim_my
  DB_USERNAME=root
  DB_PASSWORD=your_mysql_password
  COOKIE_SECURE=false
  ```
- **If using XAMPP Apache subfolder (`http://localhost/TripClaim_MY/public`):**
  ```env
  APP_URL=http://localhost/TripClaim_MY/public
  ```
- **If using a dedicated VirtualHost (`DocumentRoot .../TripClaim_MY/public`):**
  ```env
  APP_URL=http://tripclaim.local
  ```

> **Important:** Generate a strong random `APP_KEY`:
> ```bash
> php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
> ```

#### Step 3: Run Database Migrations & Reference Seed
Preview SQL statements first (optional):
```bash
php database/migrate.php up --dry-run
php database/migrate.php seed --dry-run
```
Apply all 26 tables and seed system roles, permissions, and FX rates:
```bash
php database/migrate.php up
php database/migrate.php seed
```
*(To roll back all tables: `php database/migrate.php down`)*

#### Step 4: Start the Application
- **Option A — PHP Built-in Server (Fastest):**
  ```bash
  php -S 127.0.0.1:8088 -t public
  ```
  Open your browser at: `http://127.0.0.1:8088`

- **Option B — Apache (XAMPP / Laragon):**
  Place the project in `htdocs/TripClaim_MY` (or configure `DocumentRoot` to `.../TripClaim_MY/public` using [deploy/apache-tripclaim.conf](deploy/apache-tripclaim.conf)), start Apache & MySQL, and visit `http://localhost/TripClaim_MY/public`.

#### Step 5: First Company Registration & Email Verification (Local Dev)
1. Go to `/register` and register a Malaysian SME (Company Name, SSM/BRN, optional LHDN TIN, Admin Name, Email, Password).
2. Because `MAIL_DRIVER=log` is enabled by default in `.env.example`, verification, password-reset, and employee-invite links are written to:
   `storage/logs/mail.log`
3. Open `storage/logs/mail.log`, copy the `/verify-email?token=...` URL, and open it in your browser to activate your Company Admin account.
4. Sign in at `/login`.

#### Step 6: Optional — Create a Platform Super Admin
The seed script intentionally does not hardcode a default Super Admin password. To create one:
1. Generate an Argon2id password hash:
   ```bash
   php -r "echo password_hash('YourStrongPass123!', PASSWORD_ARGON2ID) . PHP_EOL;"
   ```
2. Insert into `users` (`company_id` must be `NULL` for `super_admin`):
   ```sql
   INSERT INTO users (company_id, role_id, full_name, email, password_hash, email_verified_at, status, created_at, updated_at)
   SELECT NULL, id, 'Platform Super Admin', 'superadmin@tripclaim.my', '<PASTE_HASH_HERE>', NOW(), 'active', NOW(), NOW()
   FROM roles WHERE code = 'super_admin';
   ```

#### Step 7: Run Automated Tests
Run the self-contained functional, financial, security, and multi-tenant isolation test suite (uses `pdo_sqlite` in memory; no external DB required):
```bash
php tests/run_tests.php
```

---

### 3. Optional Production / External Integrations Setup
- **Live SMTP / FX / OCR / WhatsApp:** Implement/wire live credentials in `.env` and adapters under `src/Integrations/`.
- **Vendor Assets (Optional):** See `public/assets/vendor/README.md` if you prefer dropping official Bootstrap 5 and Chart.js files locally alongside our self-hosted `app.css` and `charts.js`.
- **Production Apache, TLS/HSTS, Backups & Monitoring:** Follow [docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md](docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md).
- **Security Testing & OWASP ASVS L2 Checklist:** See [docs/OWASP_ASVS_L2_CHECKLIST_AND_TEST_REPORT.md](docs/OWASP_ASVS_L2_CHECKLIST_AND_TEST_REPORT.md).

---

<a id="中文运行与配置指南"></a>
## 中文运行与配置指南

### 1. 运行环境与前置条件 (需要 Setup 的项目)
在运行 **TripClaim MY** 之前，请先准备好以下环境：
1. **PHP 8.2 或更高版本**：需启用以下扩展：`pdo_mysql`、`bcmath`、`fileinfo`、`mbstring`、`openssl`、`session`、`json`。
   - 如需在不连接 MySQL 的情况下运行自动化测试脚本，需启用 `pdo_sqlite`。
2. **MySQL 8.0+ 或 MariaDB 10.6+**：可使用 XAMPP、Laragon、Docker 或本地安装的 MySQL/MariaDB。
3. **Web 服务器**（二选一）：
   - **方式 A（本地快速开发）：** PHP 内置服务器 (`php -S`)。
   - **方式 B（Apache / XAMPP / Laragon）：** 启用 `mod_rewrite`（项目已内置 `public/.htaccess`）。
4. **可写存储目录：** 确保 `storage/` 目录（位于 `public/` 之外）对 PHP 可写，用于保存上传的发票收据以及本地开发日志（`storage/logs/mail.log`、`storage/logs/whatsapp.log`）。

---

### 1.5 使用 Docker Compose 一键部署运行（推荐）
如果本机已安装 **Docker Desktop / Docker Compose**：
1. 复制 `.env.example` 为 `.env`，修改 `DB_PASSWORD`、`MYSQL_ROOT_PASSWORD` 和 `APP_KEY`（保持 `DB_HOST=db` 与 `APP_URL=http://localhost:8088`）。
2. 构建并启动 PHP 8.2 Apache + MySQL 8.0 容器：
   ```bash
   docker compose up -d --build
   ```
3. 容器启动脚本会自动执行建表（26 张表）与角色/权限/汇率 Seed 初始化。
4. 浏览器打开：`http://localhost:8088`
5. 注册公司后，查看容器内的本地验证邮件链接：
   ```bash
   docker exec tripclaim_app cat /var/www/html/storage/logs/mail.log
   ```

#### 已生成的本地 Docker 演示账户（`Demo Tech SME Sdn Bhd`，Professional 套餐）
> **安全提示：** 以下账户仅用于本地 Docker（`http://localhost:8088`）演示测试。在部署到预发布或生产环境前，请务必删除演示账户或更换密码。

| 角色 | 登录邮箱 | 密码 | 权限范围 |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `superadmin@tripclaim.my` | `TcMY!D6e2f14756` | SaaS 平台租户管理、套餐状态、平台审计日志 |
| **Company Admin** | `admin@demo.my` | `TcMY!62ed4ab627` | 公司 SSM/TIN 资料、部门/项目、员工邀请、报销政策、订阅 |
| **Manager** | `manager@demo.my` | `TcMY!Ceb7c75e96` | Sales 部门出差审批、报销一级审批、预支审批、部门预算 |
| **Finance** | `finance@demo.my` | `TcMY!955623c777` | 票据与 e-Invoice 核验、财务终审、预支结算、打款记录、CSV/PDF 导出 |
| **Employee** | `employee@demo.my` | `TcMY!3d14ca6369` | 提交出差、多币种与里程报销、上传收据、申请预支款 |

---

### 2. 本地非 Docker 环境运行步骤

#### 第 1 步：创建数据库
在 MySQL / MariaDB 中创建 `utf8mb4` 数据库：
```sql
CREATE DATABASE tripclaim_my CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
*（生产环境建议为应用创建最小权限账号，详见 [docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md](docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md)。）*

#### 第 2 步：配置环境变量 (`.env`)
在项目根目录（`TripClaim_MY/`）将 `.env.example` 复制为 `.env`：
- **Windows PowerShell：**
  ```powershell
  Copy-Item .env.example .env
  ```
- **Linux / macOS：**
  ```bash
  cp .env.example .env
  ```

编辑 `.env` 中的数据库连接信息，并确保 **`APP_URL` 与你的启动方式一致**：
- **若使用 PHP 内置服务器 (`http://127.0.0.1:8088`)：**
  ```env
  APP_URL=http://127.0.0.1:8088
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=tripclaim_my
  DB_USERNAME=root
  DB_PASSWORD=你的数据库密码
  COOKIE_SECURE=false
  ```
- **若使用 XAMPP Apache 子目录 (`http://localhost/TripClaim_MY/public`)：**
  ```env
  APP_URL=http://localhost/TripClaim_MY/public
  ```
- **若使用独立 VirtualHost（将 `DocumentRoot` 指向 `.../TripClaim_MY/public`）：**
  ```env
  APP_URL=http://tripclaim.local
  ```

> **提示：** 生成一个安全的随机 `APP_KEY` 填入 `.env`：
> ```bash
> php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
> ```

#### 第 3 步：执行数据库迁移与基础数据初始化 (Seed)
可先用 `--dry-run` 预检 SQL 解析（可选）：
```bash
php database/migrate.php up --dry-run
php database/migrate.php seed --dry-run
```
正式创建 26 张数据表并写入角色、权限与基础汇率：
```bash
php database/migrate.php up
php database/migrate.php seed
```
*（如需回滚建表：`php database/migrate.php down`）*

#### 第 4 步：启动系统
- **方式 A — PHP 内置服务器（最快启动）：**
  ```bash
  php -S 127.0.0.1:8088 -t public
  ```
  然后在浏览器打开：`http://127.0.0.1:8088`

- **方式 B — Apache（XAMPP / Laragon）：**
  将项目放入 `htdocs/TripClaim_MY`（或参考 [deploy/apache-tripclaim.conf](deploy/apache-tripclaim.conf) 将网站根目录指向 `.../TripClaim_MY/public`），启动 Apache 和 MySQL，然后访问 `http://localhost/TripClaim_MY/public`。

#### 第 5 步：注册公司、激活邮箱并登录（本地开发必看）
1. 访问 `/register` 注册你的马来西亚中小企业账号（公司名称、SSM 注册号、可选 LHDN TIN、管理员姓名、邮箱、密码）。
2. 由于 `.env.example` 默认设置 `MAIL_DRIVER=log`，系统会将邮箱验证链接、重置密码链接和员工邀请链接写入本地文件：
   `storage/logs/mail.log`
3. 打开 `storage/logs/mail.log`，复制其中的 `/verify-email?token=...` 链接并在浏览器中访问，即可完成邮箱验证并激活账号。
4. 前往 `/login` 登录进入对应角色的控制台（Company Admin / Manager / Finance / Employee）。

#### 第 6 步：可选 — 创建平台超级管理员 (Super Admin)
出于安全要求，Seed 脚本不会硬编码默认超级管理员密码。如需创建 Super Admin：
1. 生成 Argon2id 密码哈希：
   ```bash
   php -r "echo password_hash('YourStrongPass123!', PASSWORD_ARGON2ID) . PHP_EOL;"
   ```
2. 在数据库中插入用户（注意 `super_admin` 的 `company_id` 必须为 `NULL`）：
   ```sql
   INSERT INTO users (company_id, role_id, full_name, email, password_hash, email_verified_at, status, created_at, updated_at)
   SELECT NULL, id, 'Platform Super Admin', 'superadmin@tripclaim.my', '<替换为上面生成的哈希>', NOW(), 'active', NOW(), NOW()
   FROM roles WHERE code = 'super_admin';
   ```

#### 第 7 步：运行自动化功能与安全测试
项目内置 37 项自动化测试（基于 `pdo_sqlite` 内存数据库，无需配置 MySQL 即可直接验证安全头、CSRF、`bcmath` 金额计算、防跨租户 IDOR、防自审批、上传校验与预支结算）：
```bash
php tests/run_tests.php
```

---

### 3. 上线与进阶配置参考
- **Apache 加固、HTTPS/TLS、数据库最小权限与备份脚本：** 参考 [docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md](docs/PRODUCTION_DEPLOYMENT_AND_HARDENING.md) 与 [deploy/backup_db.ps1](deploy/backup_db.ps1)。
- **OWASP ASVS Level 2 安全检查与测试报告：** 参考 [docs/OWASP_ASVS_L2_CHECKLIST_AND_TEST_REPORT.md](docs/OWASP_ASVS_L2_CHECKLIST_AND_TEST_REPORT.md)。
- **可选前端库替换：** 如需替换本地自托管的 Bootstrap 5 / Chart.js 官方包，见 `public/assets/vendor/README.md`。

角色	登录邮箱	密码	权限与测试范围
Super Admin	  superadmin@tripclaim.my	TcMY!D6e2f14756	SaaS 平台租户管理、套餐状态、平台审计日志
Company Admin	admin@demo.my	TcMY!62ed4ab627	公司 SSM/TIN 资料、部门/项目、员工邀请、报销政策、订阅
Manager	      manager@demo.my	TcMY!Ceb7c75e96	SALES 部门出差审批、报销一级审批、预支审批、部门预算
Finance	      finance@demo.my	TcMY!955623c777	收据与 e-Invoice 核验、财务终审、预支结算、打款登记、CSV/PDF 导出
Employee	    employee@demo.my	TcMY!3d14ca6369	提交出差、多币种与里程报销、上传收据、申请预支款

---

## License

This repository is provided for learning, reference, and non-commercial use only, under the [Creative Commons Attribution-NonCommercial 4.0 International License (CC BY-NC 4.0)](LICENSE).

You are free to read, study, and adapt the code for non-commercial purposes with attribution. **Commercial use is not permitted** without prior written permission from the author.

See the [LICENSE](LICENSE) file for the full terms.
