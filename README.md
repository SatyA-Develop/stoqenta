# Stoqenta

Stoqenta is a multi-tenant inventory and stock-intelligence platform for physical retailers. The MVP records inventory movement, identifies stock risk, and supports purchasing; it does not implement billing, checkout, tax invoices, or payment collection for retail sales.

This repository currently contains the Phase 0 design documents and the Phase 1 WordPress plugin foundation.

## Repository status

- Greenfield repository; no prior application code was present.
- WordPress and MySQL are not bundled or configured here.
- React Native begins in Phase 3 and has not been scaffolded.
- The two supplied PNG brand assets are preserved in `assets/branding/`.
- PHP, Composer, Node.js, MySQL, and WP-CLI were not available in the audit environment, so runtime integration tests could not yet be executed.

## Phase 1 plugin

Copy or mount `wordpress/wp-content/plugins/stoqenta` into a WordPress installation, then activate **Stoqenta Core**. Activation creates the Phase 1 custom tables and capabilities. WordPress must use MySQL/InnoDB and PHP 8.1 or newer.

The REST namespace is `stoqenta/v1`. Authenticated requests use WordPress authentication (cookie/nonces for the web app; application passwords or a deliberately selected token layer for clients). Tenant context is derived from membership records, never accepted as authority from arbitrary request IDs.

See [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) for scope and sequencing.
