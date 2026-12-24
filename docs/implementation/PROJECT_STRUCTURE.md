# BAKAS — Project Structure (actual, Stage 0)

Date: 2026-12-23. Fresh Laravel 13.49.0 skeleton + BOOST tooling. No BAKAS modules yet.

```
C:\laragon\www\Bakas\
├── app/                  Laravel application code (skeleton: Models/, Http/, Providers/)
├── bootstrap/            app.php / providers.php registration (Laravel 11+ structure)
├── config/               Laravel config (app, auth, database, session, ...)
├── database/
│   ├── migrations/       16 BAKAS table migrations `2026_12_24_000000..000015` plus
│   │                     `2026_12_24_133259_create_core_ledger_audit_procedures.php`
│   │                     (dependency order: password_reset_tokens, academic_departments,
│   │                      users, academic_terms, subjects, class_sections, enrollments,
│   │                      grade_formula_versions, grade_entries, grade_change_requests,
│   │                      grade_change_approvals, grade_slips, grade_concern_tickets,
│   │                      grade_ledger, ledger_head, audit_logs) — adapted to SQL Server
│   │                     and verified on SQL Server 2025: 17 physical tables (15 app +
│   │                      migrations + password_reset_tokens)
│   ├── provisioning/     01_create_logins.sql, 02_configure_database.sql,
│   │                     03_grant_application_execute.sql + README.md
│   ├── factories/ seeders/
├── docs/implementation/  Stage reports: ENVIRONMENT_BASELINE, STARTUP_REPORT,
│                         REQUIREMENT_TRACEABILITY, DECISION_REGISTER,
│                         IMPLEMENTATION_STATUS, PROJECT_STRUCTURE
├── public/               Web root served by Apache (index.php). No reference
│                         PDFs/DOCX/ZIP copies here — references live outside the webroot.
├── resources/            Blade views / CSS / JS entrypoints (skeleton)
├── routes/               web.php etc. (skeleton only, no BAKAS routes yet)
├── storage/              logs/cache/framework (gitignored runtime dirs)
├── tests/                Feature tests: ExampleTest, HealthCheckTest (pass),
                          SchemaTest (5/5 pass RefreshDatabase SQL Server bakas_test),
                          PermissionBoundaryTest (7/7 pass) — boundary + role CHECK + FK
                          constraints + filtered indexes + ownership chain + forbidden keys
├── vendor/ node_modules/ Installed dependencies (gitignored)
├── .env                  LOCAL ONLY (gitignored) — runtime bakas_app_login (least privilege)
├── .env.example          Committed placeholders only (sqlsrv, empty credentials) — tracked
├── .env.migration        LOCAL ONLY (gitignored) — `php artisan migrate --env=migration` (migration login)
├── .env.testing          LOCAL ONLY (gitignored) — PHPUnit: DB bakas_test, migration login, boundary test creds
├── .gitignore composer.json/.lock package.json/.lock
├── artisan vite.config.js phpunit.xml
└── AGENTS.md CLAUDE.md boost.json .mcp.json opencode.json .agents/ .claude/ .codex/
                          Laravel Boost agent tooling (dev dependency laravel/boost 2.11.2)
```

References (outside app and webroot): `C:\laragon\BAKAS-References\Documents\`
(handoff ZIP, extracted blueprint/audits/originals, preserved placeholder repo).

Notes:

- Directory layout will grow by stage (docs/implementation reports per stage). Do not
  create every blueprint-planned class/folder up front (prompt §4.2.4) — build coherent
  modules in dependency order.
- `.phpunit.result.cache` is a test-run artifact; ensure it stays out of commits
  (add to .gitignore if it appears in `git status`).
- Local env files `.env`, `.env.migration`, `.env.testing` are gitignored via the `.env.*`
  pattern; `!.env.example` is the tracked exception (placeholders only, no credentials).
