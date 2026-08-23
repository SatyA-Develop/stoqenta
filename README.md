# Stoqenta

Stoqenta is a multi-tenant inventory and stock-intelligence platform for physical retailers. The MVP records inventory movement, identifies stock risk, and supports purchasing; it does not implement billing, checkout, tax invoices, or payment collection for retail sales.

This repository currently contains the Phase 0 design documents plus the Phase 1 tenant foundation and Phase 2 catalog/inventory core.

## Repository status

- Greenfield repository; no prior application code was present.
- WordPress and MySQL are not bundled or configured here.
- React Native begins in Phase 3 and has not been scaffolded.
- The two supplied PNG brand assets are preserved in `assets/branding/`.
- PHP, Composer, Node.js, MySQL, and WP-CLI were not available in the audit environment, so runtime integration tests could not yet be executed.

## WordPress plugin

Copy or mount `wordpress/wp-content/plugins/stoqenta` into a WordPress installation, then activate **Stoqenta Core**. Activation creates the implemented custom tables and capabilities. WordPress must use MySQL/InnoDB and PHP 8.1 or newer. After updating plugin code, deactivate/reactivate it in a controlled environment to apply the current migration until the migration runner is expanded.

The REST namespace is `stoqenta/v1`. Authenticated requests use WordPress authentication (cookie/nonces for the web app; application passwords or a deliberately selected token layer for clients). Tenant context is derived from membership records, never accepted as authority from arbitrary request IDs.

See [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) for scope and sequencing.

Run `powershell -File tests/verify-phase1.ps1` and `powershell -File tests/verify-phase2.ps1` for repository-level checks. Runtime integration tests still require WordPress, PHP, and MySQL.
