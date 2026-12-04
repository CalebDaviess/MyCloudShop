# CloudCart

**CloudCart** is a UK tech e-commerce web application built with **PHP 8.2**, **Azure SQL** (with automatic local **SQLite** fallback), and a **Python Azure Function** for serverless order post-processing and digital receipt generation.

It was created as a multi-tier cloud computing demonstrator for the **DAT6007** assessment and includes a searchable 16-product tech catalogue, smart related-product search, a session-based shopping basket, simulated checkout with real-time stock locking, live order tracking, wish list favourites, store administration, authenticator-app MFA, and optional Microsoft Entra ID sign-in.

---

## Documentation Guide

This repository splits documentation by audience so you can jump straight to what you need:

| Document | Best for | What’s inside |
| --- | --- | --- |
| **[README.md](./README.md)** *(this file)* | First-time visitors | What CloudCart is and how to run it locally in 2 minutes |
| **[docs/USER_GUIDE.md](./docs/USER_GUIDE.md)** | Shoppers & Store Admins | Step-by-step walkthrough of searching, checkout, digital receipts, MFA, order tracking, and managing products |
| **[docs/DEVELOPER_SETUP.md](./docs/DEVELOPER_SETUP.md)** | Developers & Cloud Setup | Full local & Azure configuration, environment variables, Python Azure Function setup, GitHub Actions CI/CD, testing, and security |

---

## Quick Start: Run Locally in 2 Minutes

You do **not** need Azure or SQL Server to try CloudCart on your own computer. With no database environment variables set, CloudCart automatically creates a local SQLite database (`data/myshop.sqlite`) and seeds the 16-item tech catalogue on first load.

### 1. Requirements

- **PHP 8.2 or newer** with the `pdo_sqlite` extension enabled (plus `curl` if you also want to connect to the Azure Function locally).

Check if PHP is already installed:

```powershell
php -v
php -m | Select-String sqlite
```

If `php` is not installed on Windows yet:

- **Personal Windows PC (PowerShell):**
  ```powershell
  winget install PHP.PHP.8.3
  ```
  Then close and reopen your terminal.
- **Managed / university Windows PC (no admin rights needed):** Download the **PHP 8.2+ VS16/VS17 x64 Thread Safe ZIP** from [windows.php.net/download](https://windows.php.net/download/), extract it to `C:\Users\<your-username>\php`, copy `php.ini-development` to `php.ini`, and uncomment `extension_dir = "ext"`, `extension=pdo_sqlite`, and `extension=curl`.
- **macOS:** `brew install php`
- **Ubuntu / Debian:** `sudo apt install php8.2-cli php8.2-sqlite3 php8.2-curl`

*(See [docs/DEVELOPER_SETUP.md](./docs/DEVELOPER_SETUP.md) for detailed `php.ini` instructions.)*

### 2. Start the local server

Open a terminal in the project folder (`MyCloudShop`) and run:

```powershell
php -S 127.0.0.1:8000
```

*(If you extracted portable PHP to your user folder instead of adding it to `PATH`, run `C:\Users\<your-username>\php\php.exe -S 127.0.0.1:8000`.)*

### 3. Open CloudCart in your browser

Visit **[http://127.0.0.1:8000](http://127.0.0.1:8000)**.

On first request, CloudCart automatically:
1. Creates the local SQLite database at `data/myshop.sqlite` (ignored by Git).
2. Creates the `users`, `products`, `orders`, `order_items`, and `wishlist_items` tables.
3. Seeds all 16 UK tech products so you can browse, search, register, and place demo orders right away.

Press **`Ctrl + C`** in the terminal whenever you want to stop the server.

---

## Key Features at a Glance

- **Smart Search & Filters:** Live dropdown suggestions, department & budget filters, in-stock toggle, plural/typo tolerance, and automatic related-product fallback so searches never hit a dead end.
- **Simulated Checkout & Stock Locking:** Transactional stock reservation, free Next-Day UK delivery on orders of £100+ (£4.95 below £100), and zero real card/payment collection.
- **Serverless Digital Receipts:** Optional Python Azure Function (`POST /api/neworder`) validates committed orders without PII, computes UK 20% VAT + dispatch tier + receipt reference, logs low-stock warnings, and displays an **Azure Function verified** receipt on the confirmation screen.
- **Security Built In:** Argon2id password hashing, CSRF tokens on every state-changing form, session rotation on sign-in, RFC 6238 authenticator-app MFA, and optional Microsoft Entra ID OAuth sign-in.

---

## Next Steps

- **Want to explore the store as a shopper or admin?** Read **[docs/USER_GUIDE.md](./docs/USER_GUIDE.md)**.
- **Want to configure Azure, deploy with GitHub Actions, or run the Python Function locally?** Read **[docs/DEVELOPER_SETUP.md](./docs/DEVELOPER_SETUP.md)**.
