# BAKAS — Startup Report (Stage 0)

Date: 2026-12-23

## Summary

Greenfield BAKAS development started. A fresh **Laravel 13.49.0** project was created
with Composer on PHP 8.4.29 in a new dedicated directory, Git was initialized locally,
and the Stage 0 baseline documents were created. SQL Server and ODBC Driver 18 were not
installed at scaffolding time; both were provisioned and the connection verified on
2026-12-24 (see ENVIRONMENT_BASELINE.md). No migrations have been run yet.

## Project path

`C:\laragon\www\Bakas` — previously held only the handoff `Documents\` folder and a
placeholder repo. Those were moved intact to `C:\laragon\BAKAS-References\` (outside the
webroot) before scaffolding, per the implementation prompt (§4.2). The folder was empty
at scaffolding time; nothing unrelated was overwritten.

## Toolchain (verified, actual)

- PHP 8.4.29 ZTS x64 (CLI and Apache `mod_php`, verified independently)
- Composer 2.11.4 — `composer audit`: no advisories
- Node v24.13.0 / npm 11.14.1 — `npm audit`: 0 vulnerabilities
- Laravel Framework **13.49.0**; `laravel/boost` v2.11.2 installed as a **dev** dependency
  (Boost `boost:install` run with guidelines/skills/MCP configuration)
- PHP drivers installed this stage: Microsoft `sqlsrv`/`pdo_sqlsrv` 5.14.0 (official
  GitHub release, SHA-256 verified) — enabled in CLI and Apache, extension load verified.
- Skeleton smoke tests: 2 passed (`php artisan test`). These are default Laravel
  ExampleTests only and are not evidence for any BAKAS feature or for SQL Server.

## SQL Server status: RESOLVED (2026-12-24)

- SQL Server **2025 Developer** installed via winget (`Microsoft.SQLServer.2025.Developer`
  17.0.1000.7) — "Successfully installed", service `MSSQLSERVER` Running. Why 2025, not
  2022: the SQL Server 2022 SSEI bootstrapper is retired and failed with "This version of
  the installer is no longer supported. Please download again from the download site."
  (FatalActivityException). Blueprint does not pin a SQL Server version.
- Configured: **Mixed Mode** (`LoginMode=2`), **TCP/IP enabled**, port **1433** listening,
  `sa` enabled with the password taken from the local gitignored `.env` (value never
  printed or recorded).
- Empty **`bakas`** database created (0 user tables) — no migrations have been run yet.
- Connection verified: PHP `sqlsrv` script connected to `master` and `bakas`, `@@VERSION`
  = `Microsoft SQL Server 2025 (RTM) - 17.0.1000.7 (X64)`; `php artisan db:show` exit 0
  - SQL Server 17.00.1000, Connection `sqlsrv`, Database `bakas`, Host `127.0.0.1`,
  Port 1433, Username `sa`, Open Connections 1, Tables 0.
- ODBC Driver 18 for SQL Server 18.7.1.1 installed (registry lists it).
- Local-dev trust exception: ODBC 18's default encryption rejects SQL Server's self-signed
  certificate, so the local gitignored `.env` sets `DB_TRUST_SERVER_CERTIFICATE=true`.
  The committed config default stays `'false'` with `'encrypt' => 'yes'`; production must
  use a trusted certificate.

## 18-table budget review (preliminary)

Blueprint: 15 application tables, physical total ≤ 18 including framework/package tables.

Fresh Laravel skeleton migrations (not yet adapted, **not run against SQL Server**) would
create if kept as-is: `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`,
`jobs`, `job_batches`, `failed_jobs` + `migrations` = 9 framework-side tables. `users`
overlaps application table #2, so adapting the skeleton users migration instead of adding a
second one is required, and keeping all skeleton support tables would give
15 + 8 = **23 > 18 — over budget**.

Planned mitigation (Stage 2, to be verified before any migration runs):
`.env.example` already sets `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`
so sessions/cache/jobs need no tables. Stage 2 must remove/adapt the skeleton
sessions/cache/jobs migrations, keeping framework extras to `migrations` +
`password_reset_tokens` (= 17 total), leaving exactly 1 slot for the passkey package table
(= 18). Every package migration must be inspected before installation (prompt §4.3);
Fortify/Passkeys/Dompdf/QR/Pest are **not yet installed**, so no package table count exists yet.

## Git

- Local repository initialized in the app directory (no remote, nothing pushed).
- Baseline commit: see `git log` in the project root (hash cannot be recorded inside the
  commit that contains this file).
- `.env` is gitignored by the skeleton and verified ignored; it contains a locally generated
  `APP_KEY` and empty DB credentials. No secrets are committed.

## Exact next step

Stage 1 is complete (foundation, health check, `bakas.test` vhost, test database `bakas_test`) → next is **Stage 2 SQL Server schema** (15 tables, least-privilege logins, stored procedures) with the table-budget gate above. SQL Server provisioning is complete; re-verification is no longer a dependency.

Stage 1 completed 2026-12-24: Laragon vhost `bakas.test` → `public/` verified (HTTP 200, `/health` OK) and the 18-table budget partially adapted (skeleton sessions/cache/jobs migrations removed; see IMPLEMENTATION_STATUS.md Stage 1).
