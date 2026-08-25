# REST API

Base namespace: `/wp-json/stoqenta/v1`

## Standards

- JSON request and response bodies; UTF-8.
- WordPress authentication and HTTPS. Browser mutations require REST nonces; mobile authentication will be selected and threat-modeled before Phase 3.
- Errors use WordPress REST error codes with a stable Stoqenta code, human message, HTTP status, and optional field errors.
- Collection endpoints use bounded pagination and deterministic ordering.
- Mutable offline-capable commands will require an idempotency key.
- Organization/store identifiers constrain a request but authorization always comes from server-resolved membership.

## Phase 1 endpoints

| Method | Route | Access | Purpose |
|---|---|---|---|
| GET | `/health` | Public, minimal | Plugin/schema readiness |
| GET | `/me` | Authenticated | Identity and organization memberships |
| GET | `/business-categories` | Public | Enabled registration categories |
| GET | `/business-categories/{id}` | Public | Enabled category and configuration |
| POST | `/auth/email-otp/request` | Public, rate limited | Request a six-digit email verification code |
| POST | `/auth/email-otp/verify` | Public, attempt limited | Exchange a valid code for a short-lived verification token |
| POST | `/auth/register-verified` | Public, rate limited | Create a business after consuming the email verification token |
| GET | `/organizations` | Authenticated | Organizations visible to the current user |
| POST | `/organizations` | Authenticated + create capability | Create organization, default store, owner role, membership atomically |
| GET | `/organizations/{id}/stores` | Membership + stores.read | List accessible tenant stores |
| POST | `/organizations/{id}/stores` | Membership + stores.manage | Add a store |

Platform category mutation and public self-registration are intentionally not exposed until rate limiting, email/mobile verification, abuse controls, and admin UX are in place.

## Planned resources

## Phase 2 endpoints

| Method | Route | Permission | Purpose |
|---|---|---|---|
| GET/POST | `/organizations/{id}/products` | products.read/manage | Search/list or create products |
| GET | `/organizations/{id}/products/barcode/{barcode}` | products.read | Identify a product without changing stock |
| GET | `/organizations/{id}/inventory?store_id={id}` | inventory.read | Read store balances |
| GET/POST | `/organizations/{id}/stock-movements` | inventory.read/manage | Read or atomically record movements |

Movement POST bodies contain `store_id`, `product_id`, optional `variant_id`, `movement_type`, positive `quantity` (signed only for adjustment), and optional reason/reference values. The request must include an `Idempotency-Key` header. Supported types are `stock_in`, `stock_out`, `sale`, `return`, `damaged`, `lost`, and `adjustment`.

Stock count/reconciliation UX remains Phase 5; reorder analytics arrive in Phase 6; suppliers and purchase orders in Phase 7; subscriptions and referrals in Phases 10–11. `API.md` advertises only implemented contracts.

## Self-service identity endpoints

| Method | Route | Access | Purpose |
|---|---|---|---|
| POST | `/auth/register` | Public, rate limited | Create owner identity, organization, main store, owner membership, and 30-day trial metadata |
| POST | `/auth/login` | Public | Exchange credentials/device identity for access and rotating refresh tokens |
| POST | `/auth/refresh` | Refresh token | Rotate an unexpired mobile session |
| POST | `/auth/logout` | Authenticated | Revoke the current bearer session |

Tokens are returned only when created and stored as SHA-256 hashes server-side. Mobile clients use platform secure storage, not SQLite. Browsers use WordPress cookies through the branded `/login/` page.

## Security invariants

Repositories never execute tenant-owned lookups without an organization constraint. Store access is checked against the same organization. Request-supplied roles, owner flags, user IDs, price status, and payment status are never trusted. Sensitive actions create audit records and responses do not expose raw SQL, secrets, or cross-tenant identifiers.
