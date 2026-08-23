# Architecture

## Product boundary

Stoqenta's MVP is an inventory and purchasing system. The WordPress backend is the source of truth. React Native and the responsive WordPress web application communicate only through authenticated REST endpoints. Billing/POS is a future bounded module and must not leak into inventory movement semantics.

## System context

```text
Marketing site / Web app       Android / Tablet app
            |                           |
            +------ HTTPS REST API -----+
                            |
                  WordPress + Stoqenta Core
                            |
                    Service/repository layer
                            |
                       MySQL / InnoDB
```

WordPress posts are reserved for marketing/editorial content. Transactional and tenant data use custom tables. Background work will use Action Scheduler or a replaceable job abstraction; Redis may later back caches and locks.

## Module boundaries

1. Identity and access: WordPress users plus Stoqenta organization memberships, roles, and permissions.
2. Tenancy: organizations and stores; every tenant query is scoped by server-derived membership.
3. Category configuration: database-driven fields, features, images, settings, and onboarding.
4. Catalog: products, variants, barcodes, and category data (Phase 2).
5. Inventory: balances and immutable movements (Phase 2 onward).
6. Intelligence: factual aggregates and deterministic reorder rules; AI explains verified facts only.
7. Purchasing: suppliers, order lists, purchase orders, and receiving.
8. Commercial: trials, subscriptions, prices, and referrals, isolated behind provider interfaces.

## Multi-tenancy

The tenancy chain is `WP user -> organization_users -> organization -> stores`. Organization and store IDs in URLs filter resources but do not grant access. A request context resolver proves membership and permission before repositories execute. Platform-admin access is explicit, audited, and separated from ordinary tenant endpoints.

Tables use bigint unsigned identifiers and tenant-leading indexes. Globally shared configuration tables (for example business categories) have no organization ID. Tenant-owned unique keys include the tenant boundary.

## Inventory integrity

Future stock commands execute in a transaction and lock the inventory balance row with `SELECT ... FOR UPDATE`. They validate membership, store/product ownership, idempotency key, quantity rules, and negative-stock policy; append a movement; update the balance; and append an audit event before commit. Replays return the original result.

## Deployment topology

- Separate development, staging, and production environments.
- Managed WordPress/PHP and MySQL with TLS, automated backups, and secrets outside source control.
- Same-origin web app initially; mobile uses HTTPS API endpoints.
- CDN for public assets; object storage for uploads; worker processes for analytics and notifications as load grows.
- Health checks cover WordPress, database connectivity, migrations, and job backlog without exposing tenant data.

## Decisions and risks

- WordPress users are the authentication identity, avoiding a parallel password store.
- Custom roles are organization-scoped records; WordPress capabilities only gate platform/API entry and administration.
- The repository has no runnable WordPress environment yet. Integration behavior must be verified against supported WordPress/MySQL versions before deployment.
- Offline synchronization is deferred but all mutable mobile commands will require client-generated UUID idempotency keys and server-issued cursors.
