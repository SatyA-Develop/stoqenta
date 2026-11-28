export const syncStatuses = ['PENDING', 'SYNCING', 'SYNCED', 'FAILED', 'CONFLICT', 'CANCELLED'] as const;
export type SyncStatus = typeof syncStatuses[number];

export const movementTypes = [
  'STOCK_RECEIVED', 'SALE_STOCK_OUT', 'STOCK_ADJUSTMENT', 'DAMAGED', 'LOST',
  'RETURN', 'TRANSFER_OUT', 'TRANSFER_IN', 'STOCK_COUNT_ADJUSTMENT', 'REVERSAL', 'OTHER',
] as const;
export type MovementType = typeof movementTypes[number];

export interface LocalMovement {
  movementId: string;
  deviceId: string;
  organizationId: number;
  storeId: number;
  userId: number;
  productId: number;
  variantId: number;
  sessionId: string | null;
  movementType: MovementType;
  quantityDelta: number;
  /** True only after the user explicitly approves a stock-out shortage. */
  shortageOverride?: boolean;
  reversesMovementId: string | null;
  localCreatedAt: string;
  syncStatus: SyncStatus;
  retryCount: number;
  lastError: string | null;
}

export interface MovementDraft extends Omit<LocalMovement, 'movementId' | 'localCreatedAt' | 'syncStatus' | 'retryCount' | 'lastError'> {
  movementId?: string;
  localCreatedAt?: string;
}

export interface InventorySnapshot {
  organizationId: number;
  storeId: number;
  productId: number;
  variantId: number;
  serverQuantity: number;
  serverVersion: number;
  capturedAt: string;
}

export function effectiveStock(snapshot: InventorySnapshot | null, pending: readonly LocalMovement[]): number {
  const server = snapshot?.serverQuantity ?? 0;
  return pending
    .filter((item) => item.syncStatus !== 'SYNCED' && item.syncStatus !== 'CANCELLED')
    .reduce((quantity, item) => quantity + item.quantityDelta, server);
}
