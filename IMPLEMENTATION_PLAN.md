# Implementation plan

## Audit result

This was a new Git repository containing no application files. WordPress, React Native, and MySQL were not installed or configured, and no database credentials or environment definition existed. PHP, Composer, Node.js, npm, MySQL CLI, and WP-CLI were unavailable in the audit shell. Two approved PNG assets were supplied and are preserved. No SVG/dark/monochrome/favicon sources were supplied.

## Delivery principles

Each phase ends with migrations, API contracts, automated tests, security review, and updated documentation. Phase boundaries follow deployable capabilities. Tenant isolation, transaction integrity, idempotency, accessibility, and observability are acceptance criteria rather than cleanup tasks.

## Phases

0. **Foundation design (current):** architecture, database conventions, API standards, category configuration, branding inventory, development environment contract, and this plan.
1. **Tenant platform (current):** WordPress plugin bootstrap; forward migrations; organizations; stores; category seed/configuration storage; WordPress identities; organization roles/permissions; memberships; tenant request context; audit foundation; initial REST routes.
2. **Catalog and inventory core (implemented foundation):** products, variants/barcodes schema, dynamic category data, balances, immutable stock movements, transactions, concurrency locks, and idempotency. Product update/variant-management endpoints and full runtime integration coverage remain before Phase 2 is production-complete. No billing/POS.
3. **React Native foundation:** typed API client, authentication, secure storage, organization/store selection, category-aware navigation and product CRUD. Establish desktop responsive web shell using the shared API/design tokens.
4. **Scanning:** camera barcode scanner, manual SKU/search, keyboard-wedge Bluetooth/USB scanner support, permissions, and scan-without-mutation invariant.
5. **Inventory workflows:** stock in/out, adjustment, damage/loss/return, transfers, counts, reconciliation, audit views, and conflict tests.
6. **Deterministic intelligence:** low/out/reorder-soon status, velocity, coverage, safety stock, lead time, reorder quantity, fast/slow/dead stock, cached aggregates, and explainable formulas.
7. **Purchasing:** suppliers, supplier products, combined manual/automatic order list, purchase orders, partial receiving, and inventory posting.
8. **Category modules:** versioned presets and UI for medical, liquor, clothing, footwear, grocery, electronics, and successive categories; regulatory switches without compliance claims.
9. **Analytics:** owner dashboard, charts, exports, aggregate jobs, and multi-store reporting.
10. **Subscriptions:** provider-neutral interface, 30-day trial, monthly/6-month/annual plan data, server-verified webhooks, entitlements, and grace states.
11. **Referrals:** codes, attribution, fraud controls, ledger-based 20% credit/discount policy, limits, and auditability.
12. **Marketing WordPress site:** homepage, industries, pricing, tutorials, legal pages, real/approved stories, login/start-free flows, and responsive desktop application integration.
13. **AI and events:** configurable global/regional festivals and seasons; factual feature pipeline; AI explanations grounded only in calculated values; evaluation and cost controls.
14. **Offline sync:** local database, command outbox, UUID idempotency, cursor-based pull, deterministic conflicts, tombstones, and recovery UX.
15. **Production hardening:** penetration/tenant tests, load tests, caching/jobs, logging/alerts, backup restore drill, privacy deletion/export, Play Store preparation, and incident runbooks.

## Phase 1 file/API/database impact

- WordPress plugin under `wordpress/wp-content/plugins/stoqenta/`.
- Custom tables listed in `DATABASE.md`; no WordPress posts for tenant transactions.
- REST routes listed in `API.md`.
- No React Native files yet; the API and config schema are its future contract.

## Immediate environment work

Add a reproducible local stack (Docker or an approved local WordPress environment), supported PHP/Composer tooling, and CI. Then activate the plugin on a disposable database, run WordPress integration tests, verify uninstall/data-retention policy, and capture migration/query plans. Production secrets and user data must never enter this repository.

## Key risks

- WordPress auth for mobile needs an explicit token/session decision before Phase 3.
- WordPress `dbDelta` has schema limitations; migrations require real MySQL integration coverage.
- Category schema flexibility can become unqueryable if core searchable values are stored only as JSON.
- Offline and concurrent inventory mutations require idempotency and row locks from their first implementation.
- Referral discounts, subscriptions, medical inventory, and alcohol inventory need jurisdiction-specific legal review before production claims or workflows.
