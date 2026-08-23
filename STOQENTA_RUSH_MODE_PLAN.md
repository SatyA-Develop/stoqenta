# Stoqenta Rush Mode and real-time inventory plan

## Current implementation audit

Stoqenta currently runs locally as WordPress 6.8/PHP 8.3 with MySQL 8.4. The custom plugin owns multi-tenant organizations, stores, category configuration, products, barcodes, inventory balances, immutable stock movements, audit logs, and REST endpoints. Server movements already use MySQL transactions, `SELECT ... FOR UPDATE`, UUID movement identifiers, tenant/store/product validation, negative-stock protection, and idempotency keys.

The browser application can create a business, products, and confirmed stock movements. Barcode is stored and searchable but there is no camera scanner. There was no React Native repository, persistent client database, local queue, Rush Mode, batch synchronization, device identity, conflict/discrepancy model, stock receipt, notification, stock-count, or real-time transport when this upgrade began. WordPress authentication is currently used; mobile token authentication still requires a dedicated threat model.

## Architectural rule

The movement ledger is the history of what happened, the server balance is the authoritative global projection, and each device maintains a local effective projection:

```text
effective local stock = last known server stock + pending local deltas
```

Clients synchronize movement commands, never replacement balances. Every command has a client-generated UUID, device ID, user/tenant/store scope, session ID, local timestamp, payload hash, and sync status. A successful server acknowledgement is durable before local queue cleanup.

## Required database changes

Existing `stock_movements` and `idempotency_keys` are retained and extended rather than replaced. Versioned migrations will add device/session/source metadata and normalized movement names. Feature-owned tables will be introduced by stage:

- `rush_sessions`, `rush_session_items`, `device_sessions`, `device_sync_states`
- `inventory_discrepancies`, `sync_conflicts`
- `stock_receipts`, `stock_receipt_items`
- `stock_counts`, `stock_count_items`, `inventory_adjustments`
- `notification_preferences`, `notification_events`
- `inventory_daily_summaries`

Tenant-leading indexes cover organization/store/product, movement UUID, rush session, device, sync/conflict status, movement date, receipt date, and notification deduplication key. Server queue tables represent server-observed state only; the authoritative offline outbox remains on the device.

## API changes

The existing namespace remains `/wp-json/stoqenta/v1`. Planned resources are:

- Rush sessions: create, read, pause, resume, complete, and summary.
- `POST /sync/batch`: bounded batches with per-movement results and replay-safe UUIDs.
- Sync/device state: status, retry metadata, last acknowledged cursor.
- Discrepancies: list, inspect, note, resolve, and create confirmed adjustment/reversal.
- Stock receipts: draft/confirm/list/read/verify with partial/damaged/missing quantities.
- Inventory history and ledger with bounded date/store/product/type/user/supplier filters.
- Stock counts: create, increment local counts, review difference, and explicitly apply.

Batch responses classify each item as `synced`, `duplicate`, `conflict`, or `failed`. A batch transaction must not hide item-level outcomes. Tenant and store ownership are derived from authenticated membership for every item.

## React Native changes

The mobile application uses Expo/React Native with SQLite for durable operational data and secure platform storage for authentication secrets. SQLite owns:

- device identity metadata (non-secret UUID)
- rush sessions and their state
- immutable local movements and reversals
- cached product/barcode lookup data
- server inventory snapshots
- retryable sync outbox and acknowledgements

React state only reflects database queries; it is never the durable source. SQLite writes occur before success feedback. Rush scanning increments an aggregate session item while appending an immutable movement. Scanner debounce is configurable and based on barcode plus monotonic detection time; intentional later scans increment quantity. Quick quantity creates one movement with the requested quantity.

## WordPress/web changes

WordPress remains the API and platform-admin backend. The responsive frontend gains Rush Mode, Sync Center, discrepancy review, receipts, history/ledger, reconciliation, and stock count screens. Browser persistence can use IndexedDB for supported web Rush Mode, but mobile SQLite is the primary offline implementation. WebSockets/SSE are deferred behind an event interface; safe polling/cursor refresh is used first.

## Synchronization state machine

`PENDING -> SYNCING -> SYNCED` is the successful path. Retryable transport/server failures return to `PENDING` with exponential backoff and jitter. Validation failures become `FAILED`; stock contention becomes `CONFLICT`; explicit user cancellation becomes `CANCELLED`. No non-synced row is automatically deleted.

Auto-sync runs when connectivity and app lifecycle allow, stops at a configurable battery/network policy, and uses a single-flight device lock. Logout warns when pending data exists. Crash recovery queries unfinished sessions and pending movements from SQLite.

## Conflict and discrepancy resolution

Rush Mode may record a local stock-out beyond the device's effective stock and flags a local warning without blocking work. The server never silently permits negative global stock by default. When a batch movement exceeds the locked balance, it records a discrepancy containing requested/available/difference, movement/session/device/user context, and leaves the movement unresolved. Resolution appends a note, confirmed adjustment, or reversal; it never edits/deletes history.

## Stock receiving

A receipt is a transactional header plus items. Usable quantity is `delivered - damaged` and must be consistent with ordered/received/missing rules. Confirming a receipt appends stock-received movements and updates balances atomically. Partial purchase-order receipt state is calculated from cumulative usable receipts. Verification is an explicit actor/timestamp action. One deduplicated notification event is generated after confirmation, never per scanned item.

## Security

Tokens use OS secure storage, never SQLite/plain preferences. Local operational data receives OS-level app sandbox protection; database encryption is evaluated for threat/risk and regulated fields. Batch APIs validate authentication, membership, permission, store/product ownership, device registration, rush-session ownership, UUID format, payload hash, and batch limits. Logs and notification payloads exclude secrets.

## Staged implementation

1. **Durable local movement architecture:** React Native foundation, SQLite migrations, immutable local movement repository, server snapshots, effective-stock calculation, queue state machine, crash-safe transactions, and tests.
2. **Rush Mode UI:** session lifecycle, counters, pause/review/end, unfinished-session recovery, quick product tiles, and non-blocking discrepancy warnings.
3. **Barcode quantity handling:** continuous scanner, debounce, repeated intentional increments, quick quantity, search/recent/favorites, and unknown-barcode quick add.
4. **Sync queue:** connectivity/lifecycle triggers, backoff, logout protection, and Sync Center.
5. **Batch synchronization:** server batch endpoint, bounded payloads, individual outcomes, device state, and cursors.
6. **Idempotency hardening:** movement UUID uniqueness, payload-hash replay validation, response replay, and concurrent-request tests.
7. **Conflict/discrepancy system:** server conflict records, frontend center, resolution movements, deduplicated alerts, and 50/51 tests.
8. **Stock receiving:** receipts/items, partial/damaged/missing/usable math, verification, purchase-order integration, and summary UI.
9. **History/ledger:** chronological product history, received-history filters, ledger, aggregates, and future export contract.
10. **Notifications:** preferences, receipt email, deduplicated discrepancy email, daily summary, and delivery audit.
11. **Stock Count Mode:** physical count sessions, repeated scans, review, and explicit adjustment application.
12. **Hardening:** multi-device concurrency, offline/crash/restart tests, 100-scan performance scenario, accessibility, monitoring, backup/restore, and production threat review.

## Testing strategy

Unit tests cover movement aggregation, debounce, effective stock, queue transitions, reversal, receipt math, and discrepancy classification. SQLite integration tests prove commit-before-feedback, crash/reopen persistence, migrations, and unfinished-session recovery. WordPress/MySQL integration tests cover batch replay, row locks, two-device last-stock contention, tenant isolation, partial receipt transactions, and notification deduplication. End-to-end mobile scenarios cover 100 rapid scans, offline for 30 minutes, automatic reconnect, restart, save-later, logout warning, and Sync Center status.

No full billing, invoice, checkout, payment, GST, or receipt-printing functionality is introduced by this upgrade.
