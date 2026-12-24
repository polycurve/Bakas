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

## Stage 1 — Laravel foundation: COMPLETE (verified 2026-12-24)

Completed 2026-12-24:
- Foundation config/health checks on the skeleton; `.env`/secrets kept out of Git (gitignored .env with empty DB credentials).
- Health route GET /health (named health) returns JSON {status, app, database, time_utc}; DB ping in try/catch → ok|unavailable.
- Test: tests/Feature/HealthCheckTest.php asserts 200, status=ok, app=config('app.name'), database=ok, JSON structure.
- Executed: vendor/bin/pint --dirty --format agent → passed; php artisan test --compact → 3 passed, 8 assertions (default ExampleTests + HealthCheckTest).
- Laragon vhost created: C:\laragon\etc\apache2\sites-enabled\bakas.conf → ServerName bakas.test, DocumentRoot C:/laragon/www/Bakas/public; hosts entry 127.0.0.1 bakas.test added; Apache restarted; curl http://bakas.test/ → HTTP 200; curl http://bakas.test/health → {"status":"ok","app":"BAKAS","database":"ok","time_utc":"..."}.
- Empty SQL Server database bakas_test created via sqlcmd; phpunit.xml uses sqlsrv, DB_CONNECTION=sqlsrv, DB_HOST=127.0.0.1, DB_PORT=1433, DB_DATABASE=bakas_test (SQLite :memory: lines removed).
- .gitignore: added /.autohand/ (agent tooling scaffold); .autohand folder deleted.
- IMPLEMENTATION_STATUS.md Stage 1 changes committed in the Stage 1 checkpoint (see git log).

Stage 2 — SQL Server schema (15 tables in dependency order, stored procedures incl. internal usp_AppendLedgerEvent, separate migration/runtime logins, procedure-existence grant gate, permission negative tests, dependency gate before optional packages):

1. Create 15 application tables in dependency order, ensuring foreign-key feasibility on SQL Server; keep sessions/cache/jobs as file/file/sync (no tables).
2. Add internal stored procedure `usp_AppendLedgerEvent` for ledger event appending.
3. Set up separate migration/runtime logins with least-privilege grants; procedure-existence grant gate.
4. Implement permission negative tests to verify denied access scenarios.
5. Run dependency gate before optional package installations (Fortify/Passkeys/Alpine/Dompdf/Bacon QR/Pest).
6. Final budget check: 15 application tables + migrations + password_reset_tokens + passkey package table ≤ 18.

## Reporting rule

After every stage: update this file, REQUIREMENT_TRACEABILITY.md and DECISION_REGISTER.md,
record exact commands + exit status + output retained, and commit locally. Never claim a
test/control passed unless it was actually executed.
