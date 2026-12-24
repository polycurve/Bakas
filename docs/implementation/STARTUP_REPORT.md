# BAKAS — Startup Report (Stage 0)

Date: 2026-12-23

## Summary

Greenfield BAKAS development started. A fresh **Laravel 13.49.0** project was created
with Composer on PHP 8.4.29 in a new dedicated directory, Git was initialized locally,
and the Stage 0 baseline documents were created. **No database functionality is claimed**:
SQL Server and ODBC Driver 18 are not yet installed on this machine (see ENVIRONMENT_BASELINE.md).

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

## SQL Server status: BLOCKED (user installation required)

- SQL Server: **not installed** (no service, no listener on 1433, no `sqlcmd`)
- ODBC Driver 18: **not installed** (only legacy built-in driver present)
- Connection test: **not run / not claimed.** `.env.example` contains sqlsrv placeholders
  only (`DB_CONNECTION=sqlsrv`, `127.0.0.1:1433`, database `bakas`, empty credentials).
- Next step for the user: install SQL Server 2022 Developer edition (free for development)
  with Mixed Mode authentication, enable TCP/IP (port 1433), then install Microsoft ODBC
  Driver 18 for SQL Server. After that, re-run Stage 0 driver/connection checks before Stage 2.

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

User installs SQL Server Developer + ODBC Driver 18 → agent re-runs Stage 0 connection
verification → Stage 1 foundation (health/config) → Stage 2 SQL Server schema (15 tables,
least-privilege logins, stored procedures) with the table-budget gate above.
