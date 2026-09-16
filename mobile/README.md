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
- USB-OTG and Bluetooth HID barcode readers in keyboard mode, including Enter-suffix detection and the same repeat-scan quantity workflow used by the camera.

The same source targets Android and iOS. Store-ready `.aab`/`.ipa` production artifacts still require Expo Application Services credentials, signing identities, store metadata, privacy declarations, and final device testing.

Commands:

```powershell
cd mobile
npm install
npm test
npm run typecheck
```

## Production-connected Android APK

Production builds connect to `https://stoqenta.com/wp-json/stoqenta/v1/`. Accounts, organizations, products, and confirmed stock movements are stored in the hosted WordPress database and are available across authenticated devices.

Android may ask for permission to install an app from an unknown source when the APK is downloaded directly from the Stoqenta website. Google Play distribution still requires a Play Console account, a signed `.aab`, store metadata, declarations, and review.

For local development, override the hosted API without changing source:

```powershell
$env:EXPO_PUBLIC_STOQENTA_API_URL='http://10.0.2.2:8090/wp-json/stoqenta/v1/'
```

Authentication tokens use platform secure storage and are not stored in the local SQLite movement database.

## Dependency audit note

As of 23 August 2026, npm reports transitive moderate/high advisories in the mutually compatible Expo 57 / React Native 0.87 / Metro toolchain. It recommends an incompatible downgrade, so `npm audit fix --force` has not been used. Re-evaluate patched compatible releases before any production or store build. No critical advisory was reported in the current audit.
