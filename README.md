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

- Public website: `http://localhost:8090/`
- Owner registration: `http://localhost:8090/register/`
- Owner login: `http://localhost:8090/login/`
- Business application: `http://localhost:8090/app/`

## Windows desktop application

The `desktop/` project packages the responsive business application as a secure Windows desktop shell. Its default URL is the local business application above. See `desktop/README.md` for local launch, production URL configuration, and build instructions.

Build the portable Windows application with:

```powershell
cd desktop
npm install
npm run dist:windows
```

The public website also includes `/about/`, `/features/`, `/industries/`, `/pricing/`, `/faq/`, `/contact/`, `/privacy-policy/`, `/terms/`, `/refund-cancellation/`, and `/account-data/`. Legal text is a pre-launch draft and must receive jurisdiction-specific professional review with final entity/contact/retention/pricing details before production.

Owners register themselves; registration automatically creates their identity, organization, main store, owner membership, and 30-day trial metadata. The default local-only platform administrator remains `admin` with password `StoqentaLocal2026!`. WordPress administration is a separate platform surface and is never required for owner onboarding.

The first screen creates a business and main store. The workspace then supports adding products, recording confirmed stock movements, and viewing current inventory. Scanning/entering a barcode identifies a product but does not alter stock by itself.

Stop containers while preserving data:

```powershell
.\scripts\stop-local.ps1
```

Copy `.env.example` to `.env` and change the local credentials/port if needed. Do not reuse local credentials on the future subdomain.

## Razorpay subscription setup

Every new business receives a 30-day free trial. The single paid plan is ₹999 per month (99,900 paise), followed by a 7-day payment notice period if payment is missed. Payment collection stays disabled until Razorpay is configured.

1. Create a ₹999 monthly Plan in Razorpay Test Mode.
2. Put the Test Mode Key ID, Key Secret, Plan ID, and a new webhook secret in `.env` using the names in `.env.example`.
3. Run `docker compose up -d wordpress` so the server receives the environment settings.
4. Configure the Razorpay webhook URL as `/wp-json/stoqenta/v1/billing/razorpay/webhook` and subscribe to subscription events.

The Key Secret and webhook secret belong only on the server. Never add them to the mobile application, browser JavaScript, screenshots, or Git. Switch to Live Mode credentials only after Test Mode checkout and webhook handling have been verified end to end.

## WordPress plugin

Copy or mount `wordpress/wp-content/plugins/stoqenta` into a WordPress installation, then activate **Stoqenta Core**. Activation creates the implemented custom tables and capabilities. WordPress must use MySQL/InnoDB and PHP 8.1 or newer. After updating plugin code, deactivate/reactivate it in a controlled environment to apply the current migration until the migration runner is expanded.

The REST namespace is `stoqenta/v1`. Authenticated requests use WordPress authentication (cookie/nonces for the web app; application passwords or a deliberately selected token layer for clients). Tenant context is derived from membership records, never accepted as authority from arbitrary request IDs.

See [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) for scope and sequencing.

## Rush Mode upgrade

Stage 1 of the Rush Mode upgrade is under `mobile/`: SQLite local movements, server snapshots, effective local stock, and explicit sync-state foundations. See [STOQENTA_RUSH_MODE_PLAN.md](STOQENTA_RUSH_MODE_PLAN.md) for all 12 stages. The Rush Mode screen itself begins in Stage 2 and is not yet complete.

Run `powershell -File tests/verify-phase1.ps1` and `powershell -File tests/verify-phase2.ps1` for repository-level checks. Runtime integration tests still require WordPress, PHP, and MySQL.
