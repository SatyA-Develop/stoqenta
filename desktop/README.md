# Stoqenta Desktop

The Windows desktop application is a secure Electron shell for the responsive Stoqenta web application.

## Local testing

1. Start the WordPress stack from the repository root with `./scripts/start-local.ps1`.
2. Run `npm start` inside this directory.

The default application URL is `http://localhost:8090/app/`.

## Pointing the desktop application at production

Create `%APPDATA%/Stoqenta/config.json` after the application has run once:

```json
{
  "appUrl": "https://app.your-domain.example/app/"
}
```

For temporary testing, set `STOQENTA_APP_URL` before launching the application.

## Build

Run `npm run dist:windows`. The portable Windows executable is created in `desktop/dist/`.

The first unsigned development build may trigger a Windows SmartScreen warning. A production release should be code-signed before it is distributed to business owners.
