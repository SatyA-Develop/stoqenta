# Local development

## Requirements

- Windows with Docker Desktop running in Linux-container mode.
- Port 8090 available, or set `STOQENTA_HTTP_PORT` before starting.

## Start

Run `powershell -File scripts/start-local.ps1`. The script starts MySQL and WordPress, waits for readiness, installs WordPress on first run, activates Stoqenta, applies its schema, and configures permalinks.

URLs:

- Login: `http://localhost:8090/wp-login.php`
- Stoqenta business application: `http://localhost:8090/app/`
- Platform administration: `http://localhost:8090/wp-admin/`
- API health: `http://localhost:8090/wp-json/stoqenta/v1/health`

Default local login: `admin` / `StoqentaLocal2026!`. This credential is for localhost only and must never be used for staging or production.

## Data persistence

WordPress and MySQL use named Docker volumes. `scripts/stop-local.ps1` stops services without deleting data. A deliberate `docker compose down --volumes` would delete the local database and WordPress volume and is therefore not part of the provided scripts.

## Verification

```powershell
.\tests\verify-phase1.ps1
.\tests\verify-phase2.ps1
docker compose ps
```

PHP syntax can be checked inside the WordPress container with `php -l`. The public health endpoint must return `schema_current: true`.

## Subdomain preparation

The Docker stack is a development environment, not the production deployment. Before uploading to a subdomain, configure HTTPS, production secrets, backups, mail delivery, cron/background jobs, caching, security headers, rate limiting, and a tested migration/rollback process. Upload the plugin and approved assets; do not upload the local database or reuse local passwords.
