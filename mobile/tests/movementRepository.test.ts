import { describe, expect, it } from 'vitest';
import { effectiveStock, type InventorySnapshot, type LocalMovement } from '../src/domain/movement';
import type { LocalDatabase, SqlValue } from '../src/storage/database';
import { MovementRepository } from '../src/storage/movementRepository';

class MemoryDatabase implements LocalDatabase {
  rows = new Map<string, LocalMovement>();
  async run(sql: string, parameters: readonly SqlValue[] = []): Promise<{ changes: number }> {
    if (sql.includes('INSERT INTO local_movements')) {
      const row: LocalMovement = {
        movementId: String(parameters[0]), deviceId: String(parameters[1]), organizationId: Number(parameters[2]),
        storeId: Number(parameters[3]), userId: Number(parameters[4]), productId: Number(parameters[5]),
        variantId: Number(parameters[6]), sessionId: parameters[7] === null ? null : String(parameters[7]),
        movementType: parameters[8] as LocalMovement['movementType'], quantityDelta: Number(parameters[9]),
        reversesMovementId: parameters[10] === null ? null : String(parameters[10]), localCreatedAt: String(parameters[11]),
        syncStatus: parameters[12] as LocalMovement['syncStatus'], retryCount: Number(parameters[13]),
        lastError: parameters[14] === null ? null : String(parameters[14]),
      };
      if (this.rows.has(row.movementId)) throw new Error('duplicate_movement');
      this.rows.set(row.movementId, row); return { changes: 1 };
    }
    if (sql.includes('UPDATE local_movements')) {
      const [to, error, , id, from] = parameters;
      const row = this.rows.get(String(id));
      if (!row || row.syncStatus !== from) return { changes: 0 };
      row.syncStatus = to as LocalMovement['syncStatus']; row.lastError = error === null ? null : String(error);
      if (to === 'PENDING') row.retryCount += 1;
      return { changes: 1 };
    }
    return { changes: 0 };
  }
  async first<T>(): Promise<T | null> { return null; }
  async all<T>(sql: string, parameters: readonly SqlValue[] = []): Promise<T[]> {
    let rows = [...this.rows.values()];
    if (sql.includes('organization_id=?')) rows = rows.filter(r => r.organizationId === parameters[0] && r.storeId === parameters[1]);
    if (sql.includes('product_id=?')) rows = rows.filter(r => r.productId === parameters[2] && r.variantId === parameters[3]);
    if (sql.includes("IN ('PENDING','FAILED')")) rows = rows.filter(r => r.syncStatus === 'PENDING' || r.syncStatus === 'FAILED');
    if (sql.includes("NOT IN ('SYNCED','CANCELLED')")) rows = rows.filter(r => r.syncStatus !== 'SYNCED' && r.syncStatus !== 'CANCELLED');
    return rows as T[];
  }
  async transaction<T>(work: () => Promise<T>): Promise<T> { return work(); }
}

const draft = { deviceId:'device-1',organizationId:1,storeId:2,userId:3,productId:4,variantId:0,sessionId:'RS-1',movementType:'SALE_STOCK_OUT' as const,quantityDelta:-1,reversesMovementId:null };

describe('durable local movement foundation', () => {
  it('appends unique immutable movement commands', async () => {
    const db = new MemoryDatabase(); const repository = new MovementRepository(db);
    const first = await repository.append(draft); const second = await repository.append(draft);
    expect(first.movementId).not.toBe(second.movementId); expect(db.rows.size).toBe(2);
  });

  it('calculates server stock plus pending local deltas', async () => {
    const db = new MemoryDatabase(); const repository = new MovementRepository(db);
    await repository.append({...draft,quantityDelta:-3}); await repository.append({...draft,quantityDelta:-2});
    const snapshot: InventorySnapshot = {organizationId:1,storeId:2,productId:4,variantId:0,serverQuantity:50,serverVersion:7,capturedAt:new Date().toISOString()};
    expect(await repository.available(snapshot,1,2,4)).toBe(45);
  });

  it('does not include synced or cancelled commands in effective stock', () => {
    const movement = (status: LocalMovement['syncStatus'], delta: number): LocalMovement => ({...draft,movementId:crypto.randomUUID(),localCreatedAt:'2026-08-23T00:00:00Z',syncStatus:status,retryCount:0,lastError:null,quantityDelta:delta});
    expect(effectiveStock(null,[movement('PENDING',-2),movement('SYNCED',-3),movement('CANCELLED',-4)])).toBe(-2);
  });

  it('enforces explicit sync state transitions', async () => {
    const db = new MemoryDatabase(); const repository = new MovementRepository(db); const movement = await repository.append(draft);
    await repository.transition(movement.movementId,'PENDING','SYNCING');
    await repository.transition(movement.movementId,'SYNCING','SYNCED');
    expect(db.rows.get(movement.movementId)?.syncStatus).toBe('SYNCED');
    await expect(repository.transition(movement.movementId,'SYNCED','PENDING')).rejects.toThrow('invalid_sync_transition');
  });

  it('rejects zero-quantity movements', async () => {
    await expect(new MovementRepository(new MemoryDatabase()).append({...draft,quantityDelta:0})).rejects.toThrow('quantity_delta_must_be_nonzero');
  });
});
