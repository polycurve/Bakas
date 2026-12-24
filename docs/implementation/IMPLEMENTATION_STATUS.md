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

## Stage 2 — SQL Server schema and least privilege: COMPLETE (2026-12-24)

Completed 2026-12-24:
- Migrations: 16 table migrations `database/migrations/2026_12_24_000000..000015` (dependency order: password_reset_tokens, academic_departments, users, academic_terms, subjects, class_sections, enrollments, grade_formula_versions, grade_entries, grade_change_requests, grade_change_approvals, grade_slips, grade_concern_tickets, grade_ledger, ledger_head, audit_logs) plus `2026_12_24_133259_create_core_ledger_audit_procedures.php`. Skeleton users migration deleted.
- Executed: `php artisan migrate:fresh --force` on bakas_test and bakas → all migrations DONE. SQL verification: 17 tables (15 app + migrations + password_reset_tokens), ledger_head singleton row (head_id=1, last_sequence=0, last_hash NULL), 33 FKs, 26 CHECK constraints, 3 filtered unique indexes (UX_users_student_number_present, UX_grade_change_one_open_per_grade, UX_grade_slips_one_valid_per_student_term), 11 rowversion columns.
- Core procedures (migration 133259): dbo.usp_AppendLedgerEvent — internal, NOT granted to app role; requires caller-owned transaction (THROW 51005 if @@TRANCOUNT=0), validates params/duplicate event, SELECT ledger_head WITH (UPDLOCK, HOLDLOCK) where head_id=1, rejects concurrent head change via @expected_previous_sequence (THROW 51004), inserts grade_ledger, updates ledger_head, OUTPUT @sequence_no. dbo.usp_AppendAuditLog — EXECUTE AS OWNER; validates required fields + ISJSON; rejects forbidden sensitive keys in details_json (THROW 51013; list: password, totp, totp_code, secret, two_factor_secret, two_factor_recovery_codes, recovery_code, recovery_codes, private_key, session_token, session_id, verification_token, raw_token); server time SYSUTCDATETIME(); correlation_id defaults NEWID(); OUTPUT @audit_log_id.
- Provisioning: database/provisioning/01_create_logins.sql (logins bakas_app_login, bakas_migration_login with sqlcmd password variables), 02_configure_database.sql (users bakas_app/bakas_migration, role bakas_application_role, migration=db_owner dev only, GRANT SELECT on 15 business tables, GRANT CRUD on password_reset_tokens only, DENY INSERT/UPDATE/DELETE on 15 business tables), 03_grant_application_execute.sql (26-procedure gate; THROW 51090 if any missing; usp_AppendLedgerEvent intentionally excluded). README.md. Ran 01 once; ran 02 on bakas and bakas_test.
- Local env (all gitignored via .env.* pattern): .env runtime uses bakas_app_login (least privilege) with BAKAS_MIGRATION_DB_* and BAKAS_SA_DB_PASSWORD kept locally; .env.migration for `php artisan migrate --env=migration`; .env.testing for PHPUnit (DB bakas_test, migration login, BAKAS_APP_DB_USERNAME/PASSWORD for boundary tests). `php artisan db:show` with runtime login: SQL Server 17, Connection sqlsrv, Database bakas, Username bakas_app_login, Tables 16 (migrations table hidden from runtime role).
- Boundary verification (sqlcmd as bakas_app_login with -I i.e. QUOTED_IDENTIFIER ON): SELECT dbo.users OK; INSERT audit_logs denied (Msg 229); UPDATE users denied (Msg 229); DELETE ledger_head denied (Msg 229); EXEC usp_AppendLedgerEvent → EXECUTE permission denied (Msg 229). Gate on bakas → Msg 51090 thrown, no partial grants.
- tests/Feature/SchemaTest.php (5 tests: table list/count 17, ledger_head singleton, filtered indexes, role CHECK rejects unknown role, entry_state/mark_type separation) — pass via RefreshDatabase on SQL Server bakas_test.
- tests/Feature/PermissionBoundaryTest.php (7 tests, all pass): SELECT all 15 business tables allowed; INSERT/UPDATE/DELETE denied; internal usp_AppendLedgerEvent denied; owner-executed usp_AppendAuditLog writes via ownership chain despite DENY (test grants EXECUTE in test DB, verifies insert, revokes); forbidden sensitive keys rejected; grant gate throws when procedures missing; PDO session has QUOTED_IDENTIFIER=1 and ANSI_NULLS=1.
- Executed: `php artisan test --compact` → 15 passed, 46 assertions; `vendor/bin/pint --dirty --format agent` passed.
- Remaining for later stages: 25 caller-facing business procedures (usp_ProvisionUser ... usp_UpdateGradeConcernTicket) not yet implemented — docs name them but give no bodies; until all 26 exist the grant gate blocks EXECUTE (runtime role is currently SELECT-only + password_reset_tokens CRUD); passkeys package table pending (18th table slot).

## Stage 3 — Authentication, accounts, authorization: PARTIAL (2026-12-24)

Completed 2026-12-24:
- 3A: Installed laravel/fortify 1.45.0, laravel/passkeys 0.3.1, bacon/bacon-qr-code 3.1.1; published config/fortify.php + config/passkeys.php; passkeys migration (2026_12_24_140817_create_passkeys_table.php) → 18th physical table (cap reached); FR config features emptied; home='/dashboard'; AppServiceProvider registers Fortify::ignoreRoutes(), Passkeys::ignoreRoutes(), Passkeys::useUserModel(User::class) → package login/passwordless passkey routes suppressed (php artisan route:list --only-vendor shows only framework routes: boost, storage, up). User model adapted: primary key user_id, CREATED_AT/UPDATED_AT = *_utc, implements PasskeyUser via PasskeyAuthenticatable + Fortify TwoFactorAuthenticatable, rememberTokenName='' (no remember_token column), casts for password/two_factor_confirmed_at/last_login_at_utc/is_active/must_change_password/last_totp_step; UserFactory updated to BAKAS columns.
- 3B: Migration 2026_12_24_142116_create_user_account_procedures.php with 10 procedures: usp_ProvisionUser (admin actor, role allowlist, must_change_password=1, server-generated person_key when NULL, audit), usp_UpdateUserAccount (admin blocks own role/active change, blocks last-admin demotion, duplicate email, audit), usp_SetUserTwoFactorSecret (self only), usp_ConfirmUserTwoFactor (rowversion compare-and-set), usp_ConsumeTotpStep (atomic replay protection), usp_DisableUserTwoFactor (students only), usp_ResetUserMfa (admin, not self; clears TOTP; deletes passkeys; audit comment notes file-backed sessions cannot be revoked from SQL), usp_ReplaceRecoveryCodes (rowversion), usp_UpdatePasswordHash (self or admin; optional clear must_change_password), usp_UpdateLastLogin. Test tests/Feature/UserAccountProceduresTest.php (10 tests; uses DatabaseMigrations because XACT_ABORT ON + THROW rolls back test transactions).
- 3C: BAKAS auth flow implemented: routes /login GET+POST (login, login.store), /security/first-login-password GET+POST, /security/first-factor-enrollment GET, + /confirm POST, + /acknowledge POST, /two-factor-challenge GET+POST, /logout POST, /dashboard GET (middleware auth + session.policy). Controllers app/Http/Controllers/Auth/{LoginController,FirstLoginPasswordController,FirstFactorEnrollmentController,TwoFactorChallengeController}.php + DashboardController. Support classes app/Support/Auth/{AuthSession,TotpService,SqlRowVersion}.php; middleware app/Http/Middleware/EnforceSessionPolicy.php (alias session.policy in bootstrap/app.php) re-checks is_active every request and enforces 30-min idle + absolute lifetime 8h staff / 12h student (non-sliding) from config/bakas.php. config/bakas.php holds those values [PLAN]/[NEW] and password min length 12, pending TTL 10 min, TOTP window 1, recovery code count 8, max 5 login attempts/15 min. Views: resources/views/layouts/auth.blade.php + auth/{login,first-login-password,first-factor-enrollment,first-factor-enrollment-acknowledge,two-factor-challenge}.blade.php + dashboard.blade.php (plain HTML, no @vite/CDN). Behavior verified by tests: generic invalid-credentials error (no enumeration), inactive account rejected, rate limit after 5 failures, staff with confirmed TOTP must pass /two-factor-challenge before Auth::login, TOTP code replay rejected via usp_ConsumeTotpStep, recovery code single-use via usp_ReplaceRecoveryCodes, first-login password change clears must_change_password and forces fresh login, staff without TOTP enrolls secret + confirms code + acknowledges recovery codes then authenticated, pending state expires to /login, idle/absolute timeouts log out, logout invalidates session. Test tests/Feature/Auth/LoginFlowTest.php (16 tests). Secret/recovery codes stored with Crypt::encryptString.
- 3D: Migration 2026_12_24_150943_create_academic_grade_procedures.php with remaining 15 caller-facing procedures: usp_SaveAcademicDepartment, usp_SaveAcademicTerm, usp_SaveSubject, usp_SaveClassSection, usp_SaveEnrollment, usp_SaveGradeFormula, usp_SaveGradeDraft, usp_SubmitGradeSheet (requires caller transaction, OPENJSON entries, rowversion checks, usp_AppendLedgerEvent per entry), usp_CreateGradeChangeRequest (PRE_DEADLINE/POST_DEADLINE route by deadline/cutoff, blocks closed intake, one open request, blocks INC/DR transitions, blocks downgrade from passing grade), usp_RecordGradeChangeDecision (fresh TOTP timestamp required, maker-checker person_key, one decision per person, role/step routing PH→Dean→APPROVED or VPAA), usp_ApplyApprovedGradeChange (rowversion check, ledger event, supersede valid slips, APPLIED), usp_IssueGradeSlip (supersede valid slip, ledger event SLIP_ISSUED), usp_RevokeGradeSlip, usp_CreateGradeConcernTicket (own enrollment only), usp_UpdateGradeConcernTicket. Fixed by orchestrator: parameter ordering, EXEC expression restrictions, stray cross-section UPDATE removed. Procedure gate database/provisioning/03_grant_application_execute.sql executed on bakas and bakas_test → exit 0; EXECUTE granted to bakas_application_role on all 26 required procedures; internal usp_AppendLedgerEvent NOT granted (runtime login denied, verified via sqlcmd Msg 229); runtime login successfully executed usp_AppendAuditLog (probe row cleaned up). tests/Feature/PermissionBoundaryTest.php updated: 7 tests, gate test now asserts 26 EXECUTE grants exist and usp_AppendLedgerEvent is not granted; ownership-chain test relies on gate grant.
- Totals: 27 procedures (26 required + internal usp_AppendLedgerEvent). Full suite `php artisan test --compact` → 41 passed, 212 assertions; `vendor/bin/pint --dirty --format agent` passed.
- Remaining for Stage 3 completion (NOT implemented yet): password recovery/reset routes (/password/email, /password/reset); /profile/security page + PATCH /profile/security/password + recovery-code rotation + optional student TOTP enable/confirm/disable; /admin/users account management routes/UI (procedures ready); passkey enrollment (after full auth) and action-bound one-use passkey step-up for Registrar/Administrator ops (package actions available; package routes suppressed); audit logging wrapping of auth events (usp_AppendAuditLog calls beyond procedures); cookie hardening review; session revocation of other sessions on password reset/admin MFA reset not implemented (file sessions).

## Stage 4 — Academic structure and enrollment: NOT STARTED

Next tasks:
- Registrar structure CRUD screens/routes using the Save* academic procedures
- Enrollments and roster management
- Grade entry review/approval flows
- Policies/tests for INC/DR and change-intake windows
- Audit logging and ownership-chain verification
- Passkey step-up integration for action-bound Registrar/Admin ops

## Reporting rule

After every stage: update this file, REQUIREMENT_TRACEABILITY.md and DECISION_REGISTER.md,
record exact commands + exit status + output retained, and commit locally. Never claim a
test/control passed unless it was actually executed.
