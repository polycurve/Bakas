# BAKAS — Project Structure (actual, Stage 0)

Date: 2026-12-23. Fresh Laravel 13.49.0 skeleton + BOOST tooling. No BAKAS modules yet.

```
C:\laragon\www\Bakas\
├── app/                  Laravel application code (skeleton: Models/, Http/, Providers/)
├── bootstrap/            app.php / providers.php registration (Laravel 11+ structure)
├── config/               Laravel config (app, auth, database, session, ...)
├── database/
│   ├── migrations/       3 skeleton migrations ONLY (users+password_reset_tokens+sessions,
│   │                     cache, jobs) — NOT adapted to BAKAS yet, NOT run on SQL Server
│   ├── factories/ seeders/
├── docs/implementation/  Stage reports: ENVIRONMENT_BASELINE, STARTUP_REPORT,
│                         REQUIREMENT_TRACEABILITY, DECISION_REGISTER,
│                         IMPLEMENTATION_STATUS, PROJECT_STRUCTURE
├── public/               Web root served by Apache (index.php). No reference
│                         PDFs/DOCX/ZIP copies here — references live outside the webroot.
├── resources/            Blade views / CSS / JS entrypoints (skeleton)
├── routes/               web.php etc. (skeleton only, no BAKAS routes yet)
├── storage/              logs/cache/framework (gitignored runtime dirs)
├── tests/                Default ExampleTests (2 passing skeleton smoke tests)
├── vendor/ node_modules/ Installed dependencies (gitignored)
├── .env                  LOCAL ONLY (gitignored) — APP_KEY + placeholder sqlsrv config
├── .env.example          Committed placeholders only (sqlsrv, empty credentials)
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
