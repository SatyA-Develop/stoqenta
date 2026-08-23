# Stoqenta

Stoqenta is a multi-tenant inventory and stock-intelligence platform for physical retailers. The MVP records inventory movement, identifies stock risk, and supports purchasing; it does not implement billing, checkout, tax invoices, or payment collection for retail sales.

This repository currently contains the Phase 0 design documents plus the Phase 1 tenant foundation and Phase 2 catalog/inventory core.

## Repository status

- Greenfield repository; no prior application code was present.
- A Docker-based WordPress/MySQL local environment is included and tested.
- React Native begins in Phase 3 and has not been scaffolded.
- The two supplied PNG brand assets are preserved in `assets/branding/`.
- PHP linting, plugin activation, schema creation, health checks, and browser login-page rendering have been verified through the local containers.

## Run locally

Docker Desktop must be running. From PowerShell:

```powershell
.\scripts\start-local.ps1
```

Open `http://localhost:8090/wp-login.php`. The default local-only platform account is `admin` with password `StoqentaLocal2026!`. After login, visit the standalone business application at `http://localhost:8090/app/`. WordPress administration remains a separate platform-administrator surface.

The first screen creates a business and main store. The workspace then supports adding products, recording confirmed stock movements, and viewing current inventory. Scanning/entering a barcode identifies a product but does not alter stock by itself.

Stop containers while preserving data:

```powershell
.\scripts\stop-local.ps1
```

Copy `.env.example` to `.env` and change the local credentials/port if needed. Do not reuse local credentials on the future subdomain.

## WordPress plugin

Copy or mount `wordpress/wp-content/plugins/stoqenta` into a WordPress installation, then activate **Stoqenta Core**. Activation creates the implemented custom tables and capabilities. WordPress must use MySQL/InnoDB and PHP 8.1 or newer. After updating plugin code, deactivate/reactivate it in a controlled environment to apply the current migration until the migration runner is expanded.

The REST namespace is `stoqenta/v1`. Authenticated requests use WordPress authentication (cookie/nonces for the web app; application passwords or a deliberately selected token layer for clients). Tenant context is derived from membership records, never accepted as authority from arbitrary request IDs.

See [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) for scope and sequencing.

## Rush Mode upgrade

Stage 1 of the Rush Mode upgrade is under `mobile/`: SQLite local movements, server snapshots, effective local stock, and explicit sync-state foundations. See [STOQENTA_RUSH_MODE_PLAN.md](STOQENTA_RUSH_MODE_PLAN.md) for all 12 stages. The Rush Mode screen itself begins in Stage 2 and is not yet complete.

Run `powershell -File tests/verify-phase1.ps1` and `powershell -File tests/verify-phase2.ps1` for repository-level checks. Runtime integration tests still require WordPress, PHP, and MySQL.
