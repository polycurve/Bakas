# BAKAS — Implementation Status

## Stage 0 — Greenfield preparation: COMPLETE (verified 2026-12-24)

Completed 2026-12-23:

- Handoff package read (implementation prompt, HANDOFF_README, 00_Master_Registry) and
  extracted to references outside the webroot: `C:\laragon\BAKAS-References\Documents\`.
- Environment verified with actual output — see ENVIRONMENT_BASELINE.md.
- PHP sqlsrv/pdo_sqlsrv 5.14.0 installed and verified in CLI + Apache (extension load only).
- Fresh **Laravel 13.49.0** skeleton created in `C:\laragon\www\Bakas`; `laravel/boost`
  2.11.2 (dev) installed and `boost:install` run.
- `.env.example` set to sqlsrv placeholders (no credentials); local `.env` created by the
  skeleton (APP_KEY generated, gitignored). Session/cache/queue set to file/file/sync (table cap).
- `npm install` completed (56 packages); `composer audit` clean; `npm audit` 0 vulnerabilities.
- Skeleton smoke tests executed: `php artisan test` → 2 passed (default ExampleTests only).
- Local Git repository initialized; baseline commit made (see `git log`). No remote/push.
- The skeleton's temporary `database.sqlite` was deleted. It is not used as evidence.

**SQL Server provisioning verified 2026-12-24:**

- Microsoft ODBC Driver 18 for SQL Server **18.7.1.1** installed via winget; registry lists
  `ODBC Driver 18 for SQL Server`. (Previously blocked: only the legacy built-in driver existed.)
- SQL Server **2025 Developer** 17.0.1000.7 installed via winget -> "Successfully installed",
  service `MSSQLSERVER` Running. (Pivoted from 2022 SSEI: its installer is retired —
  "This version of the installer is no longer supported..." FatalActivityException.)
- Configured Mixed Mode (`LoginMode=2`), TCP/IP enabled, port **1433** listening, `sa`
  enabled (password from local gitignored `.env`, never printed).
- Connection verified: PHP `sqlsrv` connected to `master`, created database `bakas`,
  reconnected to `bakas`; `@@VERSION` = `Microsoft SQL Server 2025 (RTM) - 17.0.1000.7 (X64)`;
  INFORMATION_SCHEMA user tables = 0. `php artisan db:show` exit 0 -> sqlsrv, `bakas`,
  Host `127.0.0.1`, Port 1433, Username `sa`, Open Connections 1, Tables 0. **No migrations
  run yet.**

## Stage 1 — Laravel foundation: NOT STARTED (next after SQL Server verification)

Planned next concrete tasks:

1. Foundation config/health checks on the skeleton; keep `.env`/secrets out of Git.
2. Dependency gate (§4.3) for Fortify/Passkeys/Alpine/Dompdf/Bacon QR/Pest — inspect
   metadata, migrations (18-table cap), advisories before any install.
3. Then Stage 2 schema in registry dependency order (15 tables), with migration/rollback
   documentation per table group.

## Reporting rule

After every stage: update this file, REQUIREMENT_TRACEABILITY.md and DECISION_REGISTER.md,
record exact commands + exit status + output retained, and commit locally. Never claim a
test/control passed unless it was actually executed.
