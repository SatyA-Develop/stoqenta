# Database

## Conventions

Tables use the active WordPress prefix followed by `stoqenta_`. Identifiers are `bigint unsigned`; timestamps are stored as UTC `datetime`; JSON is stored in `longtext` for WordPress/MySQL compatibility and validated in PHP. InnoDB and `utf8mb4` are required. Foreign-key-like relationships are enforced in services because WordPress table lifecycle and prefixed installations make physical constraints difficult to operate consistently.

## Phase 1 schema

| Table | Purpose | Important keys |
|---|---|---|
| organizations | Tenant root and locale defaults | slug unique, status |
| stores | Store/location within a tenant | `(organization_id, code)` unique |
| business_categories | Platform-managed retail categories | slug unique, enabled/sort index |
| business_subcategories | Category children | `(category_id, slug)` unique |
| category_fields | Dynamic field definitions | `(category_id, field_key)` unique |
| category_features | Feature switches | `(category_id, feature_key)` unique |
| category_images | Category imagery references | category/purpose/locale |
| category_settings | Category configuration values | `(category_id, setting_key)` unique |
| roles | Organization-scoped role definitions | `(organization_id, role_key)` unique |
| permissions | Global permission catalog | permission_key unique |
| role_permissions | Role/permission junction | composite primary key |
| organization_users | Membership and default store/role | `(organization_id, user_id)` unique |
| audit_logs | Append-only sensitive action record | tenant/time, actor/time, entity |
| schema_migrations | Applied plugin schema versions | version primary key |

The activation migration seeds 28 business categories, the Phase 1 permission catalog, and the plugin schema version. It does not create a tenant or assign memberships implicitly.

## Phase 2 schema

Phase 2 adds `products`, `product_variants`, `product_barcodes`, `product_category_data`, `inventory`, `stock_movements`, and `idempotency_keys`. Inventory has one balance per organization/store/product/variant (`variant_id=0` means the base product). Stock movements are immutable facts containing before/after quantities. Idempotency records prevent duplicate mobile/API commands.

Later migrations add counts, sales-movement groupings, suppliers, purchase orders, subscriptions, referrals, notifications, events, recommendations, and reporting aggregates. Tables are introduced only with their owning feature.

## Tenant and indexing rules

- Every tenant-owned row includes `organization_id`; store-owned rows also include `store_id`.
- Unique SKU and barcode constraints are organization-aware.
- High-volume access paths lead with organization/store and include event time or entity ID.
- Audit and movement tables are append-only and can be range-partitioned or archived once data volume justifies it.
- Category configuration is platform-global in Phase 1; future tenant overrides use a separate override table rather than mutating shared definitions.

## Migration policy

Migrations are forward-only, idempotent, and run under an installation lock. Activation checks the stored schema version and applies outstanding steps. Destructive transformations require a staged expand/migrate/contract release and a verified backup. Production database users receive only necessary privileges.

## Backup and recovery target

Production needs encrypted daily full backups plus point-in-time recovery where the provider supports it, retained separately from the application host. Restore drills must verify table counts, checksums for critical movement ranges, and a functional API against a non-production restore.
