# BAKAS — Academic Grade Integrity Prototype

BAKAS is a Laravel 13 + SQL Server 2025 prototype for a tamper-evident academic grading
workflow: versioned grading formulas, attested grade-sheet submission, a hash-chained HMAC
ledger, multi-step grade-correction approval (Program Head → College Dean / VPAA), Registrar
application with action-bound passkey step-up, student grade portal, concerns, signed grade
slips with QR public verification, and read-only auditor views.

> **Prototype status:** implemented and verified with synthetic data only. It is **not**
> production-ready or legally/standards certified. Policy gates recorded in
> `docs/implementation/DECISION_REGISTER.md` and institutional approvals (e.g. SEAIT/Privacy
> Officer for public slip verification) are required before real academic data is used.

## Stack

- Laravel 13.49, PHP 8.4, SQL Server 2025 Developer (ODBC Driver 18, `sqlsrv`/`pdo_sqlsrv` 5.14)
- `laravel/fortify` 1.45, `laravel/passkeys` 0.3.1, `bacon/bacon-qr-code` 3.1.1,
  `barryvdh/laravel-dompdf` 3.1.2, `brick/math` 1.0.0
- Plain accessible Blade views (no CDN, no Vite build required at runtime); file-backed
  session/cache (18 physical table cap)

## Verification state

- **18 physical tables** (15 business + `migrations` + `password_reset_tokens` + `passkeys`),
  **27 stored procedures** (26 caller-facing + internal `usp_AppendLedgerEvent`)
- **`php artisan test --compact` → 141 passed, 1017 assertions** on SQL Server
- `vendor/bin/pint --dirty --format agent` passed; `composer audit` clean; `npm audit` 0
- Least-privilege SQL role: SELECT + DENY direct DML on business tables; EXECUTE granted on
  exactly the 26 caller-facing procedures via the grant gate
- Encrypted backup + `RESTORE VERIFYONLY WITH CHECKSUM` + disposable restore drill executed
- Fresh disposable-database migrate → provision → rollback → re-migrate → full-lifecycle UAT
  drill executed

## Quick start

See **`docs/implementation/SETUP_GUIDE.md`** for full installation. In short:

```powershell
composer install
npm install
# create SQL Server DBs, server logins (database/provisioning/01_create_logins.sql),
# local gitignored .env / .env.migration / .env.testing
php artisan migrate --env=migration --force
# run 02_configure_database.sql and 03_grant_application_execute.sql on each database
php artisan test --compact
```

Health check: `GET /health` → `{"status":"ok","app":"BAKAS","database":"ok","time_utc":"..."}`.

## Documentation (`docs/implementation/`)

| Document | Contents |
|---|---|
| `FINAL_HANDOVER.md` | Consolidated handover: capabilities by role, routes, env vars, limitations |
| `IMPLEMENTATION_STATUS.md` | Stage-by-stage implementation record with exact evidence |
| `DECISION_REGISTER.md` | Policy gates `[OPEN]` and implementation choices `[NEW]` |
| `REQUIREMENT_TRACEABILITY.md` | FR/NFR traceability to files, tables, and tests |
| `UAT_MATRIX.md` | Automated UAT matrix, controls status, human UAT checklist |
| `ROLE_GUIDE.md` | Per-role capabilities, routes, and constraints |
| `SETUP_GUIDE.md` | Offline setup, provisioning, backup/restore, env reference |
| `DISPOSABLE_DB_DRILL.md` | Fresh empty-DB migration, rollback, re-migrate, UAT drill |
| `BACKUP_RESTORE_DRILL.md` | Encrypted SQL Server backup + restore drill |
| `ENVIRONMENT_BASELINE.md` | Verified toolchain and environment baseline |
| `PROJECT_STRUCTURE.md` | Repository structure |
| `STARTUP_REPORT.md` | Initial handoff-package extraction report |

## Key routes

- Auth: `/login`, `/two-factor-challenge`, `/security/first-login-password`,
  `/security/first-factor-enrollment`, `/password/email`, `/password/reset`, `/logout`
- Account: `/profile/security` (+ password, recovery codes, student TOTP, passkeys)
- Admin: `/admin/users…` (provision, update, MFA reset)
- Registrar: `/registrar/{departments,terms,subjects,sections}`, rosters,
  `/registrar/changes/approved-for-application`, `/registrar/slips`,
  `/registrar/ledger/verify`
- Instructor: `/instructor/sections`, gradebook, formulas, submit, change requests
- Approval workflow: `/changes/queues/{program-head,college-dean,vpaa}`, `/changes/{id}`,
  decisions, `/changes/{id}/apply`, `/changes/{id}/evidence`
- Student: `/student/{grades,concerns,slips}`, `/concerns/{ticket}`
- Auditor: `/auditor/ledger/verify`, `/auditor/security-events`
- Public: `/slips/verify/{token}`, `/slips/verify/{token}/compare`

## Recorded limitations (highlights)

- WebAuthn browser ceremony JS is built (`public/js/passkey-ceremony.js`); no ceremony has run
  against a real authenticator yet — it needs a secure context (HTTPS or localhost). Slip PDF
  QR codes are GD-rasterized PNGs, visually inspected and machine-decoded (see
  `docs/implementation/VISUAL_VERIFICATION.md`).
- Evidence uploads are malware-scanned when `BAKAS_EVIDENCE_SCAN_COMMAND` is configured
  (fail-closed `EvidenceScanner`; disabled by default — set it in production). Allowlist,
  5 MB limit, randomized names outside webroot, sha256 re-verified on download always apply.
- No session revocation on other devices after password reset / admin MFA reset (file-backed
  sessions; no session table due to the 18-table cap).
- `GRADE_CHANGE_APPROVED` ledger event is not emitted (approvals live in
  `grade_change_approvals` + `audit_logs`).
- `ROUND_HALF_UP` conversion, INC/DR/GWA/honors rules, public slip disclosure and other policy
  gates remain `[OPEN]` in `DECISION_REGISTER.md`.
- No manual screen-reader audit (axe-core checks pass on sampled pages; see
  `docs/implementation/VISUAL_VERIFICATION.md`), no load/scale test at production rates, no
  off-host restore with exported certificate. Production must run `php artisan config:cache`
  (mitigates a verified concurrent-request defect on Windows/Apache; see `SETUP_GUIDE.md` §7).
- FR-18 deadlines / INC tracker is implemented alert-only (Registrar/Instructor/Student
  deadline views + INC register; no INC completion policy invented).
- No git remote configured; nothing pushed.

## License

Prototype developed for SEAIT academic use; not for public distribution. Laravel is licensed
under the MIT license.
