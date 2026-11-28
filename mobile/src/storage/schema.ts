export const LOCAL_SCHEMA_VERSION = 2;

export const schemaStatements = [
  `CREATE TABLE IF NOT EXISTS local_schema_migrations (
    version INTEGER PRIMARY KEY NOT NULL,
    applied_at TEXT NOT NULL
  )`,
  `CREATE TABLE IF NOT EXISTS device_metadata (
    device_id TEXT PRIMARY KEY NOT NULL,
    created_at TEXT NOT NULL
  )`,
  `CREATE TABLE IF NOT EXISTS inventory_snapshots (
    organization_id INTEGER NOT NULL,
    store_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    variant_id INTEGER NOT NULL DEFAULT 0,
    server_quantity REAL NOT NULL,
    server_version INTEGER NOT NULL,
    captured_at TEXT NOT NULL,
    PRIMARY KEY (organization_id, store_id, product_id, variant_id)
  )`,
  `CREATE TABLE IF NOT EXISTS local_movements (
    movement_id TEXT PRIMARY KEY NOT NULL,
    device_id TEXT NOT NULL,
    organization_id INTEGER NOT NULL,
    store_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    variant_id INTEGER NOT NULL DEFAULT 0,
    session_id TEXT,
    movement_type TEXT NOT NULL,
    quantity_delta REAL NOT NULL,
    shortage_override INTEGER NOT NULL DEFAULT 0,
    reverses_movement_id TEXT,
    local_created_at TEXT NOT NULL,
    sync_status TEXT NOT NULL DEFAULT 'PENDING',
    retry_count INTEGER NOT NULL DEFAULT 0,
    last_error TEXT,
    CHECK (quantity_delta <> 0),
    CHECK (sync_status IN ('PENDING','SYNCING','SYNCED','FAILED','CONFLICT','CANCELLED'))
  )`,
  `CREATE INDEX IF NOT EXISTS local_movements_sync_queue
    ON local_movements (organization_id, store_id, sync_status, local_created_at)`,
  `CREATE INDEX IF NOT EXISTS local_movements_product
    ON local_movements (organization_id, store_id, product_id, variant_id, local_created_at)`,
  `CREATE INDEX IF NOT EXISTS local_movements_session
    ON local_movements (session_id, local_created_at)`,
] as const;
