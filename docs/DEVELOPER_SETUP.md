# CloudCart Developer & Azure Setup Guide

This guide covers the codebase architecture, local development (PHP + SQLite/SQL Server + Python Azure Function), automated tests, Azure cloud configuration, and GitHub Actions CI/CD workflows.

For a quick local launch, see [README.md](../README.md). For shopper and admin usage, see [USER_GUIDE.md](./USER_GUIDE.md).

---

## 1. Architecture Overview

```mermaid
flowchart LR
    User["Browser (Edge / Chrome)"] -->|"HTTPS"| WebApp["Azure App Service\nPHP 8.2 (firstwebpage-Caleb)"]
    WebApp -->|"TLS / sqlsrv"| SQL["Azure SQL Database\n(mycardiffmet-caleb / myDatabase)"]
    WebApp -->|"POST /api/neworder\n(x-functions-key, no PII)"| Func["Azure Function App\nPython 3.12 (cloudcart-orders-function)"]
    Func -->|"Telemetry & low-stock logs"| AppIns["Application Insights"]
    Func -->|"Host state"| Storage["Azure Storage Account"]
    WebApp -.->|"Optional OAuth2 / OIDC"| Entra["Microsoft Entra ID"]
```

- **Frontend & Storefront Tier:** PHP 8.2 web app (`index.php`, `home.php`, `product.php`, `cart.php`, `success.php`, `account.php`, `admin.php`) plus JSON endpoints under `api/` (`api/search_suggest.php`, `api/order_status.php`) and static assets under `assets/{css,js,images}/`.
- **Data Tier:** Dual-driver `ShopDatabase` class (`src/Database/ShopDatabase.php`) using `sqlsrv` for Azure SQL in production and automatically falling back to local SQLite (`pdo_sqlite`) when no SQL Server credentials are configured.
- **Serverless Processing Tier:** Python 3.12 Azure Function (`azure_function/function_app.py`) exposing `GET /api/health` and `POST /api/neworder` for idempotent receipt generation, UK VAT & dispatch calculation, and low-stock alerting.

---

## 2. Repository Structure

| Path | Purpose |
| --- | --- |
| `app.php` | Central bootstrap loader (`env`, `session`, `headers`, `ShopDatabase`, `Security`, `Commerce`, `Layout`) |
| `index.php` / `home.php` / `index.html` | Storefront entry points (`index.html` redirects to `home.php` to avoid App Service Nginx `/index.php` routing quirks) |
| `product.php`, `cart.php`, `success.php` | Product detail, basket + transactional checkout, and order confirmation + digital receipt view |
| `account.php`, `admin.php`, `login.php`, `register.php`, `oauth.php` | Customer account/MFA, store admin studio, authentication, and Microsoft Entra ID callback |
| `api/` | JSON endpoints for live header search suggestions (`search_suggest.php`) and order-tracking polling (`order_status.php`) |
| `assets/` | Static frontend files split into `css/styles.css`, `js/store.js`, and `images/hero-*.svg` |
| `assessment/` | DAT6007 assessment briefs and presentation slides (excluded from Azure deployment) |
| `docs/` | User guide (`USER_GUIDE.md`) and developer setup guide (`DEVELOPER_SETUP.md`) |
| `src/Bootstrap/` | Environment helper (`env.php`), session/Redis config (`session.php`), security headers (`headers.php`) |
| `src/Commerce/` | Smart search & catalogue helpers (`catalogue.php`), bag totals (`cart.php`), Azure Function client (`orders.php`) |
| `src/Database/ShopDatabase.php` | Dual SQL Server / SQLite database wrapper, auto-schema creation, and idempotent 16-product seeder |
| `src/Security/` | Auth helpers (`auth.php`), CSRF (`csrf.php`), TOTP MFA (`totp.php`), Entra ID OIDC (`entra.php`) |
| `src/View/Layout.php` | Shared header, live search bar, subnav, flash banners, and footer |
| `azure_function/` | Python v2 Azure Function (`function_app.py`, `host.json`, `requirements.txt`, `tests/test_function_app.py`) |
| `database/schema.sql` | Standalone T-SQL schema script for provisioning Azure SQL manually |
| `.github/workflows/` | Automated CI/CD for PHP App Service (`main_firstwebpage-caleb.yml`) and Python Function (`deploy-azure-function.yml`) |

---

## 3. Local Development Setup

### A. Install & configure PHP 8.2+

CloudCart requires **PHP 8.2+** with the **`pdo_sqlite`** extension (and **`curl`** if calling the Azure Function locally).

#### Windows (with `winget`)
```powershell
winget install PHP.PHP.8.3
```
Reopen PowerShell and verify:
```powershell
php -v
php -m | Select-String "pdo_sqlite|curl"
```

#### Windows (portable ZIP — no administrator rights required)
1. Download the **PHP 8.2 or 8.3 x64 Thread Safe ZIP** from [windows.php.net/download](https://windows.php.net/download/).
2. Extract it to a user folder such as `C:\Users\<your-username>\php`.
3. Copy `php.ini-development` to `php.ini` inside that folder and uncomment these lines:
   ```ini
   extension_dir = "ext"
   extension=curl
   extension=openssl
   extension=pdo_sqlite
   extension=sqlite3
   ```
4. Add `C:\Users\<your-username>\php` to your user `PATH` (or invoke `php.exe` by full path).

#### macOS / Linux
```bash
# macOS (Homebrew)
brew install php

# Ubuntu / Debian
sudo apt update && sudo apt install -y php8.2-cli php8.2-sqlite3 php8.2-curl
```

### B. Run CloudCart locally (SQLite mode)

From the repository root:

```powershell
php -S 127.0.0.1:8000
```

Open **[http://127.0.0.1:8000](http://127.0.0.1:8000)**.

- **Database file:** Created automatically at `data/myshop.sqlite` (already gitignored). Set `DATA_DIRECTORY` to override the directory.
- **Test Store Admin locally:** Set `ADMIN_EMAIL` before starting PHP:
  ```powershell
  $env:ADMIN_EMAIL = "admin@example.com"
  php -S 127.0.0.1:8000
  ```
  Register or sign in with `admin@example.com` to unlock **Manage Store** (`admin.php`).

### C. Run locally against SQL Server (optional)

Install the PHP `sqlsrv` extension and set:

```powershell
$env:DB_DRIVER   = "sqlsrv"
$env:DB_SERVER   = "tcp:<your-server>.database.windows.net,1433"
$env:DB_DATABASE = "<your-database>"
$env:DB_USERNAME = "<your-db-user>"
$env:DB_PASSWORD = "<your-db-password>"
php -S 127.0.0.1:8000
```

To pre-provision Azure SQL tables manually instead of relying on first-boot schema creation, run [`database/schema.sql`](../database/schema.sql).

### D. Run & test the Python Azure Function locally

Run unit tests (no Azure subscription or Functions host required):

```powershell
python -m unittest discover -s azure_function/tests -v
```

To run the Functions host locally, install **Python 3.12** and **Azure Functions Core Tools v4**, then from `azure_function/`:

```powershell
python -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
func start
```

In a second terminal (repository root), point local PHP at the local Function host:

```powershell
$env:CLOUDCART_ORDER_FUNCTION_URL = "http://127.0.0.1:7071/api/neworder"
$env:CLOUDCART_ORDER_FUNCTION_KEY = "local-dev-key"
php -S 127.0.0.1:8000
```

Check `http://127.0.0.1:7071/api/health` and place a demo order in CloudCart to verify the **Azure Function verified** digital receipt appears on `success.php`.

---

## 4. Environment Variables Reference

Configure these in **Azure App Service → Settings → Environment variables** (never commit secrets to Git):

| Variable | Required | Purpose |
| --- | --- | --- |
| `MYSHOP_DB_DRIVER` / `DB_DRIVER` | Azure SQL | Set to `sqlsrv` to connect to Azure SQL (`sqlite` fallback is used if omitted without password) |
| `SQLSRV_SERVER` / `DB_SERVER` | Azure SQL | Server & port, e.g. `tcp:mycardiffmet-caleb.database.windows.net,1433` |
| `SQLSRV_DATABASE` / `DB_DATABASE` | Azure SQL | Azure SQL database name (e.g. `myDatabase`) |
| `SQLSRV_UID` / `DB_USERNAME` | Azure SQL | Database login username |
| `SQLSRV_PWD` / `DB_PASSWORD` | Azure SQL | Database password (store as secret) |
| `ADMIN_EMAIL` | Optional | Email address automatically promoted to store administrator on sign-in |
| `CLOUDCART_ORDER_FUNCTION_URL` | Optional | HTTPS endpoint ending in `/api/neworder` (set automatically by GitHub Actions) |
| `CLOUDCART_ORDER_FUNCTION_KEY` | Optional | `CloudCartNewOrder` function key sent via `x-functions-key` header (set automatically by GitHub Actions) |
| `ENTRA_TENANT_ID` | Optional | Microsoft Entra ID directory (tenant) GUID |
| `ENTRA_CLIENT_ID` | Optional | Microsoft Entra application (client) ID |
| `ENTRA_CLIENT_SECRET` | Optional | Microsoft Entra client secret |
| `ENTRA_REDIRECT_URI` | Optional | Exact registered callback URL: `https://<your-host>/oauth.php` |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_TLS` | Scaling | Optional Redis session store for multi-instance App Service scaling (requires PHP `redis` extension) |
| `DATA_DIRECTORY` | Local only | Custom directory path for local SQLite file |

---

## 5. Azure Cloud Setup & CI/CD

### Recommended Resource Group Layout (`myshop-workshop-rg`, Switzerland North)

Keep all CloudCart resources in one resource group and region for clean lifecycle management, minimal checkout latency, and unified GitHub Actions OIDC permissions:

- **App Service (Linux, PHP 8.2):** `firstwebpage-Caleb` + its Linux App Service Plan
- **Azure SQL Server & Database:** `mycardiffmet-caleb` / `myDatabase`
- **Function App (Linux, Python 3.12, Consumption Y1, Functions v4):** `cloudcart-orders-function` + its Consumption Plan
- **Storage Account:** Required by Azure Functions (`AzureWebJobsStorage`)
- **Application Insights:** Captures Function invocations, performance, and low-stock warning logs
- **User-Assigned Managed Identity (OIDC):** Used by GitHub Actions (`azure/login@v2`) for passwordless deployments

### GitHub Actions Workflows

1. **PHP Storefront — [`.github/workflows/main_firstwebpage-caleb.yml`](../.github/workflows/main_firstwebpage-caleb.yml)**
   - Triggers on push to `main` or manual dispatch.
   - Lints every `.php` file with `php -l`, packages the storefront (excluding `azure_function/`, `assessment/`, `docs/`, PDFs, and slides), configures PHP 8.2 + `startup.sh`, deploys to `firstwebpage-Caleb`, and verifies HTTP 200 on `/home.php`.

2. **Python Azure Function — [`.github/workflows/deploy-azure-function.yml`](../.github/workflows/deploy-azure-function.yml)**
   - Triggers automatically on pushes to `main` modifying `azure_function/**` or the workflow file, plus manual `workflow_dispatch`.
   - Runs `python -m unittest discover -s azure_function/tests -v`.
   - Deploys `./azure_function` with remote Oryx build to `cloudcart-orders-function` (overrideable via GitHub variable `AZURE_FUNCTION_APP_NAME`):
     - **Option A (Recommended — same resource group `myshop-workshop-rg`):** Uses existing Azure OIDC secrets (`AZUREAPPSERVICE_*`) with no extra Function secrets needed, automatically fetches the `CloudCartNewOrder` function key via `az functionapp function keys list`, and configures `CLOUDCART_ORDER_FUNCTION_URL` + `CLOUDCART_ORDER_FUNCTION_KEY` on `firstwebpage-Caleb`.
     - **Option B (Cross-resource-group fallback):** If the Function App is in a different resource group, add repository secrets `AZURE_FUNCTIONAPP_PUBLISH_PROFILE` and `CLOUDCART_ORDER_FUNCTION_KEY`.
   - Runs live smoke tests against `GET /api/health` and `POST /api/neworder` verifying `"accepted": true` and `"receipt_number"`.

---

## 6. Security & Scaling Notes

- **Passwords & Sessions:** Passwords use Argon2id (`PASSWORD_ARGON2ID` when available, otherwise `PASSWORD_DEFAULT`). Session IDs rotate on authentication, cookies use `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS, and all state-changing forms enforce CSRF tokens.
- **MFA & OAuth:** TOTP MFA implements RFC 6238; Entra ID sign-in uses `state`, `nonce`, PKCE, and Microsoft signing-key verification without auto-linking unverified existing password accounts.
- **Transactional Stock Integrity:** Checkout uses `WITH (UPDLOCK, ROWLOCK)` on Azure SQL (and `BEGIN IMMEDIATE` on SQLite) with deterministic product-ID ordering to prevent overselling and deadlocks.
- **PII Minimization:** The JSON payload sent to `POST /api/neworder` contains only order ID, event ID, status, GBP totals, and item names/quantities/remaining stock — never customer names, emails, or addresses.
- **Scaling:** For multi-instance horizontal autoscale, pair an autoscale-capable App Service Plan with Azure Cache for Redis (`REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_TLS=1`) and Azure Front Door for static asset caching (`/assets/*`) while keeping dynamic pages uncached (`Cache-Control: no-store`). Note that if the PHP `redis` extension is unavailable, `session.php` logs an error and falls back to file-based sessions.
