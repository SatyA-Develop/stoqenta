import * as SQLite from 'expo-sqlite';
import { LOCAL_SCHEMA_VERSION, schemaStatements } from './schema';

export type SqlValue = string | number | null;

export interface LocalDatabase {
  run(sql: string, parameters?: readonly SqlValue[]): Promise<{ changes: number }>;
  first<T>(sql: string, parameters?: readonly SqlValue[]): Promise<T | null>;
  all<T>(sql: string, parameters?: readonly SqlValue[]): Promise<T[]>;
  transaction<T>(work: () => Promise<T>): Promise<T>;
}

export async function openLocalDatabase(): Promise<LocalDatabase> {
  const database = await SQLite.openDatabaseAsync('stoqenta.db');
  await database.execAsync('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;');
  for (const statement of schemaStatements) await database.execAsync(statement);
  // Existing installations need this explicit migration because CREATE TABLE IF
  // NOT EXISTS does not add new columns to their already-created queue table.
  const movementColumns = await database.getAllAsync<{ name: string }>('PRAGMA table_info(local_movements)');
  if (!movementColumns.some((column) => column.name === 'shortage_override')) {
    await database.execAsync('ALTER TABLE local_movements ADD COLUMN shortage_override INTEGER NOT NULL DEFAULT 0');
  }
  await database.runAsync(
    'INSERT OR IGNORE INTO local_schema_migrations (version, applied_at) VALUES (?, ?)',
    LOCAL_SCHEMA_VERSION,
    new Date().toISOString(),
  );
  return {
    run: async (sql, parameters = []) => {
      const result = await database.runAsync(sql, [...parameters]);
      return { changes: result.changes };
    },
    first: (sql, parameters = []) => database.getFirstAsync(sql, [...parameters]),
    all: (sql, parameters = []) => database.getAllAsync(sql, [...parameters]),
    transaction: async (work) => {
      let value!: Awaited<ReturnType<typeof work>>;
      await database.withExclusiveTransactionAsync(async () => { value = await work(); });
      return value;
    },
  };
}
