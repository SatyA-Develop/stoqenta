# Stoqenta mobile foundation

This directory contains the Stage 1 React Native local-movement foundation for Rush Mode. It is not yet a complete runnable screen/application; Rush Mode UI begins in Stage 2.

Implemented:

- Expo/React Native dependency baseline.
- SQLite WAL database and versioned local schema.
- Immutable client-generated UUID movement commands.
- Persistent sync statuses and indexed pending queue.
- Separate authoritative server snapshots and effective local-stock calculation.
- Explicit replay/retry/conflict state-transition rules.
- Unit tests for UUID uniqueness, effective stock, synced/cancelled exclusion, transitions, and quantity validation.
- Native registration and login entry screens.
- Shared authentication client with rotating bearer sessions and platform secure-token storage.

Commands:

```powershell
cd mobile
npm install
npm test
npm run typecheck
```

Authentication secrets must use platform secure storage in the later authentication stage; they must not be stored in this SQLite database.

## Dependency audit note

As of 23 August 2026, npm reports transitive moderate/high advisories in the mutually compatible Expo 57 / React Native 0.87 / Metro toolchain. It recommends an incompatible downgrade, so `npm audit fix --force` has not been used. Re-evaluate patched compatible releases before any production or store build. No critical advisory was reported in the current audit.
