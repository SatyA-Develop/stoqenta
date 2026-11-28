import type { InventorySnapshot, LocalMovement, MovementDraft, SyncStatus } from '../domain/movement';
import { effectiveStock } from '../domain/movement';
import type { LocalDatabase } from './database';

const allowedTransitions: Record<SyncStatus, readonly SyncStatus[]> = {
  PENDING: ['SYNCING', 'CANCELLED'], SYNCING: ['SYNCED', 'PENDING', 'FAILED', 'CONFLICT'],
  SYNCED: [], FAILED: ['PENDING', 'CANCELLED'], CONFLICT: ['PENDING', 'CANCELLED'], CANCELLED: [],
};

export class MovementRepository {
  constructor(private readonly database: LocalDatabase) {}

  async append(draft: MovementDraft): Promise<LocalMovement> {
    if (!Number.isFinite(draft.quantityDelta) || draft.quantityDelta === 0) throw new Error('quantity_delta_must_be_nonzero');
    const movement: LocalMovement = {
      ...draft,
      shortageOverride: !!draft.shortageOverride,
      movementId: draft.movementId ?? crypto.randomUUID(),
      localCreatedAt: draft.localCreatedAt ?? new Date().toISOString(),
      syncStatus: 'PENDING', retryCount: 0, lastError: null,
    };
    await this.database.run(
      `INSERT INTO local_movements
       (movement_id,device_id,organization_id,store_id,user_id,product_id,variant_id,session_id,movement_type,quantity_delta,shortage_override,reverses_movement_id,local_created_at,sync_status,retry_count,last_error)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)`,
      [movement.movementId,movement.deviceId,movement.organizationId,movement.storeId,movement.userId,movement.productId,movement.variantId,movement.sessionId,movement.movementType,movement.quantityDelta,movement.shortageOverride ? 1 : 0,movement.reversesMovementId,movement.localCreatedAt,movement.syncStatus,movement.retryCount,movement.lastError],
    );
    return movement;
  }

  async pending(organizationId: number, storeId: number, limit = 100): Promise<LocalMovement[]> {
    return this.database.all<LocalMovement>(
      `SELECT movement_id AS movementId,device_id AS deviceId,organization_id AS organizationId,store_id AS storeId,user_id AS userId,
       product_id AS productId,variant_id AS variantId,session_id AS sessionId,movement_type AS movementType,quantity_delta AS quantityDelta,shortage_override AS shortageOverride,
       reverses_movement_id AS reversesMovementId,local_created_at AS localCreatedAt,sync_status AS syncStatus,retry_count AS retryCount,last_error AS lastError
       FROM local_movements WHERE organization_id=? AND store_id=? AND sync_status IN ('PENDING','FAILED') ORDER BY local_created_at,movement_id LIMIT ?`,
      [organizationId, storeId, Math.min(500, Math.max(1, limit))],
    );
  }

  async transition(movementId: string, from: SyncStatus, to: SyncStatus, lastError: string | null = null): Promise<void> {
    if (!allowedTransitions[from].includes(to)) throw new Error('invalid_sync_transition');
    const result = await this.database.run(
      `UPDATE local_movements SET sync_status=?,last_error=?,retry_count=retry_count+CASE WHEN ?='PENDING' THEN 1 ELSE 0 END
       WHERE movement_id=? AND sync_status=?`, [to, lastError, to, movementId, from],
    );
    if (result.changes !== 1) throw new Error('movement_transition_conflict');
  }

  async available(snapshot: InventorySnapshot | null, organizationId: number, storeId: number, productId: number, variantId = 0): Promise<number> {
    const rows = await this.database.all<LocalMovement>(
      `SELECT quantity_delta AS quantityDelta,sync_status AS syncStatus FROM local_movements
       WHERE organization_id=? AND store_id=? AND product_id=? AND variant_id=? AND sync_status NOT IN ('SYNCED','CANCELLED')`,
      [organizationId, storeId, productId, variantId],
    );
    return effectiveStock(snapshot, rows);
  }
}
