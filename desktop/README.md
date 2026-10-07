# Stoqenta Desktop

The Windows desktop application is a secure Electron shell for the responsive Stoqenta web application. Its assisted Windows installer creates desktop and Start Menu shortcuts. On launch, owners choose **Register my business** or **Log in**; successful login opens the inventory workspace with Stock In and Stock Out movements.

USB and Bluetooth barcode scanners work in keyboard/HID mode with an Enter or Tab suffix. Use the scanner field in Stock In or Sell; repeated scans of the same barcode increase the pending quantity.

## Local testing

1. Start the WordPress stack from the repository root with `./scripts/start-local.ps1`.
2. Run `npm start` inside this directory.

The packaged application opens `https://stoqenta.com/app/` by default. For local-only testing, start with `STOQENTA_APP_URL=http://localhost:8090/app/ npm start`.

## Pointing the desktop application at production

Create `%APPDATA%/Stoqenta/config.json` after the application has run once:

```json
{
    "appUrl": "https://stoqenta.com/app/"
}
```

For temporary testing, set `STOQENTA_APP_URL` before launching the application.

## Build

Run `npm run dist:windows`. The Windows installer is created in `desktop/dist/` as `Stoqenta-Setup-<version>.exe`.

Run `npm run dist:mac` on macOS to create DMG and ZIP packages. Public macOS distribution requires an Apple Developer certificate and notarization; public Windows distribution should use a trusted code-signing certificate. Both desktop clients check the hosted Stoqenta release manifest at startup and offer a download when a newer signed release is available.

The first unsigned development build may trigger a Windows SmartScreen warning. A production release should be code-signed before it is distributed to business owners.
