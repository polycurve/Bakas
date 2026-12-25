# BAKAS — Final Handover Summary (Stage 10, PARTIAL)

Date: 2026-12-25. App root: `C:\laragon\www\Bakas` (Laragon site `http://bakas.test`).
References (handoff package + originals): `C:\laragon\BAKAS-References\Documents\handoff\`.
Git: local `master` only — **no remote, nothing pushed**.

## Stack and verification state

- Laravel 13.49.0, PHP 8.4.29 (ZTS, Apache `mod_php`), SQL Server 2025 Developer
  (`127.0.0.1:1433`, database `bakas`; test DB `bakas_test`; ODBC Driver 18; msphpsql 5.14.0).
- **18 physical tables** (15 application + `migrations` + `password_reset_tokens` + `passkeys`)
  and **27 stored procedures** (26 caller-facing + internal `usp_AppendLedgerEvent`).
- Test suite: `php artisan test --compact` → **124 passed, 855 assertions** (all on SQL Server).
- `composer audit`: no advisories; `npm audit`: 0 vulnerabilities; Pint passed.
- Latest code commits: Stages 0–8 complete (with recorded gaps), Stage 9 partial
  (ledger/auditor views, evidence uploads, encrypted backup/restore drill, log-redaction review).

## Role capabilities implemented

| Role | Implemented |
|---|---|
| INSTRUCTOR | Assigned sections, formula versions (locked once grades use them), draft grades (NUMERIC/INC/DR), submit sheet (attestation + fresh TOTP → ledger events), request corrections with private evidence upload |
| PROGRAM_HEAD | Pre-deadline recommendation queue + RECOMMEND/REJECT with fresh TOTP (maker-checker by person_key) |
| COLLEGE_DEAN | Pre-deadline approval queue + APPROVE/REJECT with fresh TOTP |
| VPAA | Post-deadline queue + APPROVE/REJECT with fresh TOTP (timely accepted requests stay processable) |
| REGISTRAR | Departments/terms/subjects/sections, rosters, approved-correction application (action-bound passkey step-up), grade slips issue/revoke (passkey step-up for revoke), ledger verify |
| STUDENT | Own grades + ledger history, concerns (own enrollments), own slips + PDF |
| ADMINISTRATOR | Account provision/update (allowlisted roles, temp password, `must_change_password`), deactivation/last-admin guard, MFA reset with passkey step-up; no grade access |
| AUDITOR | Read-only ledger verification and redacted security-events views |
| External VERIFIER | Public `/slips/verify/{token}` (Valid/Superseded/Revoked/Invalid) + optional compare (match/no-match only) |

## Key routes (highlights)

Auth: `/login`, `/two-factor-challenge`, `/security/first-login-password`,
`/security/first-factor-enrollment`, `/password/email`, `/password/reset`, `/logout`.
Account: `/profile/security` + password/recovery-codes/student-TOTP/passkeys endpoints.
Admin: `/admin/users…` (incl. `/mfa-reset`).
Registrar: `/registrar/{departments,terms,subjects,sections}`, `/registrar/sections/{section}/enrollments`,
`/registrar/changes/approved-for-application`, `/changes/{id}/apply`, `/registrar/slips`,
`/registrar/students/{student}/terms/{term}/slips`, `/registrar/slips/{slip}/revoke|pdf`,
`/registrar/ledger/verify`.
Instructor: `/instructor/sections`, `/{section}/gradebook`, `/{section}/formulas`,
`/instructor/formula-versions/{version}`, `/instructor/grade-entries/{entry}`,
`/instructor/sections/{section}/submit`, `/instructor/grade-entries/{entry}/change-requests`.
Changes: `/changes/queues/{program-head,college-dean,vpaa}`, `/changes/{id}`,
`/changes/{id}/{program-head,delegate...}-decision` (program-head-decision / college-dean-decision /
vpaa-decision), `/changes/{id}/evidence`.
Student: `/student/{grades,grades/{entry}/history,concerns,slips,slips/{slip}/pdf}`.
Concerns: `/concerns/{ticket}` GET/PATCH.
Public: `/slips/verify/{token}`, `/slips/verify/{token}/compare`.
Auditor: `/auditor/ledger/verify`, `/auditor/security-events`.

## Setup / operations reference

- Environment: `.env` (runtime, least-privilege `bakas_app_login`), `.env.migration`
  (`php artisan migrate --env=migration`), `.env.testing` (SQL Server `bakas_test`).
  All gitignored. Provisioning: `database/provisioning/01_create_logins.sql`,
  `02_configure_database.sql`, `03_grant_application_execute.sql`, `README.md`.
- Migrations: `php artisan migrate --env=migration --force` (SQL Server only; no SQLite).
- Tests: `php artisan test --compact` (after tests run, re-apply provisioning 02 + gate 03 on `bakas_test`).
- Backup/restore drill record: `docs/implementation/BACKUP_RESTORE_DRILL.md`.
- Env var reference (non-secret): `APP_NAME/URL`, `DB_CONNECTION=sqlsrv`, `DB_HOST/PORT/DATABASE`,
  `DB_USERNAME/DB_PASSWORD` (local secrets), `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE=false`
  (local dev overrides true in `.env` only), `LEDGER_HMAC_KEY_VERSION`, `LEDGER_HMAC_KEY_V1`,
  `SLIP_SIGNING_KEY_VERSION`, `SLIP_SIGNING_KEY_V1`, `SESSION_DRIVER=file`, `CACHE_STORE=file`,
  `QUEUE_CONNECTION=sync`. See `.env.example` for placeholders/comments.

## Known limitations / unresolved (see `DECISION_REGISTER.md` items 1–47)

- Policy gates still [OPEN] per handoff prompt §5 (3FA "final approval" wording, ROUND_HALF_UP
  conversion, INC/DR/GWA/honors, attendance conflict, correction cutoff semantics, downgrade rule,
  Program Head mapping, identity proof/person_key linking, public slip privacy approval,
  SUBMITTED vs FINAL). The prototype uses conservative defaults and synthetic data only.
- WebAuthn browser ceremony JS is not built (passkey options/confirm/verify server endpoints and
  the action-bound one-use step-up marker service are implemented and tested server-side).
- No malware scanning (not available on this machine); evidence uploads are allowlisted,
  size-limited, randomized, stored outside webroot, sha256-verified on download.
- Session revocation of other devices after password reset/MFA reset not implemented
  (file-backed sessions; adding a sessions table would breach the 18-table cap).
- `GRADE_CHANGE_APPROVED` ledger event not emitted (approvals recorded in
  `grade_change_approvals` + `audit_logs`); `totp_action_hash` passed NULL.
- Formula editor is a JSON textarea; multiple active formula versions possible (highest
  version_no selected); GWA/honors deferred.
- Stage 9 still open: 24-screen/accessibility/responsive audit, browser-rendering tests,
  PDF/QR visual verification, off-host restore with exported certificate.
- Stage 10 remaining: fresh disposable-DB migration + synthetic seed + full workflow drill,
  UAT matrix execution, offline setup/role guides, final README/registry/traceability revision.
- This prototype is **not** production-ready or legally/standards certified; institutional
  approval and independent review are required before real academic data is used.
