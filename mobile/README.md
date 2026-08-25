# Stoqenta mobile foundation

This directory contains the shared Expo/React Native application for Android and iOS plus the Stage 1 local-movement foundation for Rush Mode.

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
- Premium authenticated inventory dashboard for phones and tablets.
- Live product balances, low-stock state, pull-to-refresh, and Stock In/Stock Out recording.
- Automatic first-run guidance with a replayable help action.
- Native camera barcode scanning for EAN, UPC, Code 39/93/128, ITF-14, Codabar, and QR codes.
- Existing-product barcode lookup and quick creation when a scanned barcode is new.
- Continuous scan sessions with immediate product lookup, confirmation sound/haptics, units-per-scan carton handling, and rapid single-unit Stock Out.

The same source targets Android and iOS. Store-ready `.aab`/`.ipa` production artifacts still require Expo Application Services credentials, signing identities, store metadata, privacy declarations, and final device testing.

Commands:

```powershell
cd mobile
npm install
npm test
npm run typecheck
```

## Local Android APK

`release/Stoqenta-Android-0.4.0-local.apk` is the locally built Android test app. This build connects to `http://192.168.29.212:8090`, so the phone must be on the same Wi-Fi network as the development computer and the local Stoqenta server must remain running.

Android may ask for permission to install an app from an unknown source. This APK is for local device testing; create a separately signed production build before store distribution.

Authentication secrets must use platform secure storage in the later authentication stage; they must not be stored in this SQLite database.

## Dependency audit note

As of 23 August 2026, npm reports transitive moderate/high advisories in the mutually compatible Expo 57 / React Native 0.87 / Metro toolchain. It recommends an incompatible downgrade, so `npm audit fix --force` has not been used. Re-evaluate patched compatible releases before any production or store build. No critical advisory was reported in the current audit.
