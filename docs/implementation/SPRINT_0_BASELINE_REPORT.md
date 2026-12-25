# BAKAS — Sprint 0 Baseline & Containment Report

**Date:** 2026-12-25
**Scope:** Sprint 0 only (baseline and containment). No application code, schema, stored
procedures, grants, dependencies, UI, or other project documentation were modified during
the baseline itself; no branch, commit, or push was created. This report file is the only
repository addition (written at Kirby's request).
**Controlling work order:** `BAKAS_FINAL_STABILIZATION_AUDIT_FOR_AI_DEVELOPER.md`
(independent read-only audit at repo HEAD `e42c713`; read completely, all 800 lines).
**Raw evidence directory (outside the repo):** `C:\laragon\tmp\bakas-sprint0-evidence\`

---

## 1. Git state

| Item | Value |
|---|---|
| Branch | `main` (tracks `origin/main`, in sync) |
| Full HEAD | `b6e9d054bacdf3472a5bbbf187b2785a25e7ac2a` (`b6e9d05`) |
| Working tree | **CLEAN** — `git status --porcelain=v1 --branch` returned only `## main...origin/main`; no modified or untracked files |
| Remote | `origin https://github.com/polycurve/Bakas.git` |

## 2. HEAD vs audited commit `e42c713`

**HEAD has moved.** Exactly one commit exists since `e42c713`:

- **`b6e9d05`** — "Fix TOTP step math (standard RFC 6238 codes now verify), add enrollment QR +
  copy key, global auth banners + expiry messages, TotpCompatibilityTest + EnrollmentUxTest,
  ci.ps1 step fix" (33 files, +511/−146).

Changes since the audit baseline (reconciled below against this HEAD):
- **TOTP step-math bug fixed** in `app/Support/Auth/TotpService.php` (`Google2FA::getTimestamp()`
  already returns the 30-second step; removed the extra `intdiv(..., 30)`). Test helpers
  updated to the same standard formula; new `tests/Unit/TotpCompatibilityTest.php` verifies
  against an independent RFC 6238 implementation.
- **Enrollment UX**: server-rendered QR PNG (new shared `app/Support/Qr/QrPng.php`, also used
  by `SlipService`), Copy key button, explicit `otpauth` parameters (`algorithm=SHA1`,
  `digits=6`, `period=30`), global status/error banners in `layouts/auth.blade.php`, explicit
  expiry messages; new `tests/Feature/Stage10/EnrollmentUxTest.php`.
- `scripts/ci.ps1` fixed so all five steps run (previously an `exit` inside a Step block
  terminated the script before browser smoke).
- `scripts/make-dev-accounts.php` only Pint-formatted (logic unchanged).
- Docs updated to 154 tests / 1116 assertions in some files; many stale statements remain
  (finding P2-04).

## 3. Environment actually used

| Component | Verified value |
|---|---|
| PHP | 8.4.29 (cli) ZTS Visual C++ 2022 x64 |
| SQLSRV / PDO_SQLSRV | 5.14.0+21120 (both loaded in CLI) |
| Laravel | 13.49.0 |
| Composer | 2.11.4 |
| Node / npm | v24.13.0 / 11.14.1 |
| SQL Server | Microsoft SQL Server 2025 (RTM) 17.0.1000.7 X64; `SERVERPROPERTY('Edition')` = **Standard Developer Edition (64-bit)**; ProductLevel RTM |
| ODBC drivers | ODBC Driver 18 for SQL Server + ODBC Driver 17 for SQL Server (64-bit and 32-bit); legacy `SQL Server` driver also present |
| Apache | Apache/2.4.66 (Win64) running from `C:\laragon\bin\apache\httpd-2.4.66-260223-Win64-VS18\bin\httpd.exe` (a 2.4.72 directory also exists but is not the running process) |
| Laragon | 8.11.0.41218 |

Note: a `sqlsrv_drivers()` probe errored (`Call to undefined function`) — that function is
not part of msphpsql; the ODBC driver list was read from Windows instead.

## 4. Disposable SQL Server test database

- **Test DB: `bakas_test`** — set in `phpunit.xml` (`DB_CONNECTION=sqlsrv`,
  `DB_HOST=127.0.0.1`, `DB_DATABASE=bakas_test`) and in `.env.testing`
  (`DB_DATABASE=bakas_test`).
- Server databases present: `master`, `tempdb`, `model`, `msdb`, `bakas` (dev/runtime DB),
  `bakas_test` (dedicated disposable test DB).
- Runtime `.env` and `.env.migration` both target `bakas`. In Sprint 0 **no tests,
  migrations, seeders, tamper tests, or account scripts were run against `bakas`**; only
  read-only metadata queries plus one audit probe on `bakas_test` (probe row deleted;
  remaining = 0 verified).
- Tests use `DatabaseMigrations` → migrate:fresh/rollback on `bakas_test`.
- After the baseline run, `bakas_test` was restored: `php artisan migrate --env=migration
  --force` exit 0, provisioning `02` exit 0, gate `03` exit 0 → **18 tables / 27 procedures /
  26 EXECUTE grants**.
- Seeders were **not** run. `scripts/make-dev-accounts.php` was **not** run; it refuses
  unless `.env.migration` `DB_DATABASE === 'bakas'` (dev DB, not test DB).
- **Containment gap (P2-01):** `tests/TestCase.php` has **no code guard** asserting the DB
  name is `bakas_test` before `migrate:fresh`; safety currently relies on `phpunit.xml` /
  `.env.testing`. A mis-set env could make a destructive test run target another database.
- No secrets, passwords, keys, or connection strings were printed.

## 5. Baseline evidence (all actually executed; raw files in `C:\laragon\tmp\bakas-sprint0-evidence\`)

| Check | Command | Result |
|---|---|---|
| Full test suite | `php artisan test --compact` | **exit 0 — 154 tests, 154 passed, 1116 assertions, 0 failures, 0 skipped, duration 162,948 ms** (`tests-baseline.txt`) |
| Routes (app) | `php artisan route:list --except-vendor` | **90 routes** (`routes-except-vendor.txt`) |
| Routes (vendor/package) | `php artisan route:list --only-vendor` | **4 routes**: `POST _boost/browser-logs` (laravel/boost dev tool), `GET|HEAD storage/{path}`, `PUT storage/{path}` (local disk), `GET|HEAD up` (framework health). **No package login / register / passwordless-passkey / auth routes.** All auth & passkey routes are app-owned (`routes/web.php`) |
| Tables (`bakas`) | sqlcmd `sys.tables` | **18**: academic_departments, academic_terms, audit_logs, class_sections, enrollments, grade_change_approvals, grade_change_requests, grade_concern_tickets, grade_entries, grade_formula_versions, grade_ledger, grade_slips, ledger_head, migrations, passkeys, password_reset_tokens, subjects, users (`tables-bakas.txt`) |
| Procedures (`bakas`) | sqlcmd `sys.procedures` | **27**: usp_AppendAuditLog, usp_AppendLedgerEvent, usp_ApplyApprovedGradeChange, usp_ConfirmUserTwoFactor, usp_ConsumeTotpStep, usp_CreateGradeChangeRequest, usp_CreateGradeConcernTicket, usp_DisableUserTwoFactor, usp_IssueGradeSlip, usp_ProvisionUser, usp_RecordGradeChangeDecision, usp_ReplaceRecoveryCodes, usp_ResetUserMfa, usp_RevokeGradeSlip, usp_SaveAcademicDepartment, usp_SaveAcademicTerm, usp_SaveClassSection, usp_SaveEnrollment, usp_SaveGradeDraft, usp_SaveGradeFormula, usp_SaveSubject, usp_SetUserTwoFactorSecret, usp_SubmitGradeSheet, usp_UpdateGradeConcernTicket, usp_UpdateLastLogin, usp_UpdatePasswordHash, usp_UpdateUserAccount (`procs-bakas.txt`) |
| Grants (`bakas`) | sqlcmd `sys.database_permissions` | `bakas_application_role`: **26 EXECUTE grants on 26 procedures**; `usp_AppendLedgerEvent` granted = **0**; SELECT grants on 17 tables (15 business + `password_reset_tokens` + `passkeys`); 45 DML DENY rows (15 business tables × INSERT/UPDATE/DELETE) (`grants-bakas.txt`, `granted-procs-bakas.txt`) |
| Runtime login boundary (`bakas_test`, login `bakas_app_login`) | sqlcmd as app login | SELECT users **allowed** (0 rows); `UPDATE ledger_head` → **Msg 229 denied**; `DELETE users` → **Msg 229 denied**; `UPDATE grade_entries` → **Msg 229 denied**; `INSERT academic_departments` → **Msg 229 denied**; `EXEC usp_AppendLedgerEvent` → **Msg 229 denied**; `EXEC usp_AppendAuditLog` (granted) **succeeded** (audit_log_id 1/2); probe row deleted, remaining = 0 (`boundary-*.txt`) |
| composer audit | `composer audit --no-interaction` | exit 0 — "No security vulnerability advisories found." (`composer-audit.txt`) |
| npm audit | `npm audit` | exit 0 — "found 0 vulnerabilities" (`npm-audit.txt`) |
| Pint | `php vendor\bin\pint --test --format agent` | exit 0 — passed (`pint-test.txt`) |
| `bakas_test` restored | migrate + provisioning 02 + gate 03 | exit 0 / exit 0 / exit 0 → 18 tables / 27 procedures / 26 grants (`restore-*.txt`) |

Commands not run / limitations: `sqlsrv_drivers()` probe errored (function undefined in
msphpsql; used Windows ODBC driver list instead); browser smoke, backup/restore drills were
not re-run in Sprint 0 (not part of the baseline list; earlier recorded evidence remains in
project docs).

## 6. Finding-status table (against HEAD `b6e9d05`)

**Status key:** `STILL OPEN` · `ALREADY FIXED — EVIDENCE PROVIDED` ·
`CHANGED — NEEDS RE-AUDIT` · `BLOCKED — HUMAN OR POLICY DECISION REQUIRED` ·
`UNTESTED / UNVERIFIED`

### P0 findings

| ID | Status | Evidence at current HEAD |
|---|---|---|
| P0-01 | **STILL OPEN** | `scripts/make-dev-accounts.php` only guard is `DB_DATABASE === 'bakas'` (L41-42); no `APP_ENV`/host check; `--password=` accepted in argv (L55-56); one shared temp password; direct `users`/`passkeys` writes without audit |
| P0-02 | **BLOCKED — HUMAN OR POLICY DECISION REQUIRED** | All protected-action tests inject a `passkey.step_up` session marker (`Stage3CompletionTest.php:290,312,384`, `GradeChangeWorkflowTest.php:234`, `EndToEndWorkflowTest.php:294`, `SlipsAndPortalTest.php:264`); no real ceremony recorded; no negative session-marker expiry/mismatch/replay/wrong-user tests found. Real Windows Hello ceremony is human-gated. |
| P0-03 | **STILL OPEN** | `Profile/PasskeyController::confirmOptions()` (L118) / `confirm()` (L135, L156) only check `hasPending()` and call `markVerified()`; nonce/action/target/user from `PasskeyStepUp::begin()` is never compared in `confirm()`. |
| P0-04 | **STILL OPEN** | `StudentPortalController::grades()` query (L18-36) returns all `grade_entries` for the student's enrollments with no `entry_state` filter (DRAFT visible); no units/verbal label/GWA. |
| P0-05 | **STILL OPEN** | `SlipService::compare()` accepts a subset (`return $pairs > 0`; no count/complete-set check) and accepts `percentage_normalized` as an alternative candidate to `seait_grade`. |
| P0-06 | **STILL OPEN** | `SlipService::verify()` checks snapshot hash + HMAC signature only and returns DB `slip_status`; no status/ledger cross-check; `LedgerVerifier` contains no slip handling (grep `slip` = 0 hits). |
| P0-07 | **STILL OPEN** | `usp_CreateGradeChangeRequest` checks only `@actor_role = 'INSTRUCTOR'` (never compares `@actor_user_id` to `@section_instructor`); `usp_RecordGradeChangeDecision` L1341/1348 allows any role holder when assigned IDs are NULL; `ChangeQueueController::show` L141-145 allows any PH/DEAN/VPAA/REGISTRAR; `EvidenceController` L33-36 same; `ConcernController` L15,52-63 any staff role + arbitrary ticket status transitions. |
| P0-08 | **STILL OPEN** | Only `usp_SubmitGradeSheet` (L743) and `usp_AppendLedgerEvent` check `@@TRANCOUNT`; `usp_RevokeGradeSlip` appends ledger only `IF @event_id IS NOT NULL AND @@TRANCOUNT > 0` (L1743) — silent skip; apply/decision mutate before append; only 2 controllers use `DB::transaction` (`ChangeApplicationController`, `ChangeQueueController`; plus `SlipService`); `usp_SaveGradeDraft` contains 0 `usp_AppendAuditLog` calls. |
| P0-09 | **STILL OPEN** | `usp_ApplyApprovedGradeChange` updates grade entries without `component_scores_json`/`grade_content_hash` (grep: no matches); `SLIP_SUPERSEDED` absent across app/database/tests; `LedgerVerifier` reconciliation compares only `mark_type`, `percentage_raw`, `percentage_normalized`, `seait_grade` (L190-200). |
| P0-10 | **STILL OPEN** | `EnforceSessionPolicy`: `auth.started_at` defaults to `now` and is not persisted; only `is_active` rechecked; no `must_change_password`/staff TOTP recheck; grep for session epoch/version/revocation = 0 hits; pending-auth state not bound to account-state snapshot (`AuthSession`). |
| P0-11 | **BLOCKED — HUMAN OR POLICY DECISION REQUIRED** | `AdminUserController::ROLE_ALLOWLIST` includes `ADMINISTRATOR` (L20-28); temporary password flashed via session (L116-117 `with('temporary_password', ...)`); no dual control. Audit requires Kirby to select policy (a) forbid via UI/bootstrap-only or (b) second-admin approval. |
| P0-12 | **STILL OPEN** | Route suppression verified this baseline: 90 app routes, 4 vendor routes only (`_boost/browser-logs`, `storage` GET/PUT, `up`) — no package auth/register/passkey-login route exists; `config/passkeys.php` still holds package middleware settings. Acceptance regression test asserting the exact route set is **not present** in `tests/` (no route-inventory test). |
| P0-13 | **STILL OPEN** | `usp_ProvisionUser` accepts `@person_key UNIQUEIDENTIFIER = NULL` and uses it when non-null, else `NEWID()`; controller does not pass it, but direct `EXEC` with a supplied key is possible. |

### P1 findings

| ID | Status | Evidence at current HEAD |
|---|---|---|
| P1-01 | **STILL OPEN** | `resources/views/dashboard.blade.php` extends `layouts.auth`, shows name/role/Sign out only; `DashboardController::__invoke()` returns view with no data. |
| P1-02 | **CHANGED — NEEDS RE-AUDIT** | **Fixed in `b6e9d05`**: QR code added for otpauth URI (`QrPng`, `FirstFactorEnrollmentController`, `ProfileSecurityController`, views). **Still open**: no `RateLimiter` in either enrollment confirm; three separate procedure calls not in one `DB::transaction` (`FirstFactorEnrollmentController` L85,90,106; `ProfileSecurityController` L147,150,157); `.env.example` `SESSION_ENCRYPT=false`. |
| P1-03 | **STILL OPEN** | `config/bakas.php` `password_min_length => 12`; views `minlength="12"` (first-login, reset-password, security); `.env.example` `BCRYPT_ROUNDS=12`, no `config/hashing.php` (framework default bcrypt); no denylist code. Requires recorded decision before implementing 15-char/Argon2id. |
| P1-04 | **STILL OPEN** | `LoginController` L47 `if (! $user || ! Hash::check(...` short-circuits unknown email (timing oracle); `AuditLogger` has no IP/user-agent parameters; `AdminUserController` injects `AuditLogger` (L7,L32) but never calls it; audit calls exist only in ProfileSecurity/Login/Evidence/GradeChangeRequest/Passkey/AuthSession. |
| P1-05 | **STILL OPEN** | `GradebookController::updateFormula` has no draft recompute; `usp_SubmitGradeSheet` has no section-status/deadline/completeness checks, attestation only non-empty-checked and never stored, new formula always `is_active=1`; `FormulaEngine::canonicalJson` plain `json_encode` (no ksort/NFC); `usp_SaveGradeFormula` accepts caller `definition_hash_hex` without recompute; correction request computes from active formula rather than entry's formula version and stores no proposed component scores. |
| P1-06 | **STILL OPEN** | `evidence_reference`/`evidence_file` both nullable (L48-49); plain evidence reference passed through to procedure (L57,152); `storeAs` after DB insert (L169); scanner disabled by default (config env null; no scan command in `.env`); `@totp_action_hash = NULL` (`ChangeQueueController` L290). |
| P1-07 | **STILL OPEN** | `SlipService::issue`: `WITH (TABLOCKX, HOLDLOCK)` + `max('grade_slip_id') + 1` (L76-78); `renderPdf` after transaction (L158); snapshot filters `entry_state IN ('SUBMITTED','FINAL')` only (L437), no enrollment-status check; `StudentPortalController::slipPdf` L145 renders stored snapshot without signature/hash verification; no watermark. |
| P1-08 | **STILL OPEN** | `component_scores_json` decoded via `json_decode` and re-encoded (`GradeSubmissionService` L87-98); `CanonicalJson` normalizes string values NFC but not object keys; verifier loads all rows `->get()` (L32) and reconciliation `->get()` (L153); envelope `event_id`/`schema_version` not checked; `ledger_head` read outside transaction in `ChangeApplicationController` L95, `ChangeQueueController` L235, `SlipService` L89/L184; no key-strength validation observed. |
| P1-09 | **STILL OPEN** | Raw enums rendered in views (admin users index/show, queue, registrar-approved, changes show, security-events); no StatusBadge/badge/danger-button/aria-current/skip-link markup found. |
| P1-10 | **STILL OPEN** | Decision forms inline per row in `changes/queue.blade.php` (L52-56); gradebook per-row `<details>`/`old()` forms and attestation merged into gradebook (`GradebookController` L190-197); two-submit passkey step-up flow unchanged; no PH student-reference masking seen. |
| P1-11 | **STILL OPEN** | `resources/css/app.css` = 339 bytes scaffold; `resources/js/app.js` = 3 bytes; 0 views use `@vite`; tokens duplicated across `app.blade.php`, `auth.blade.php`, `verify.blade.php`, `welcome.blade.php`; `vite.config.js` still references bunny fonts; 3 `->links()` calls (Tailwind markup not styled); no `aria-invalid`/`aria-describedby`/skip-link. |
| P1-12 | **STILL OPEN** | `usp_SaveGradeDraft` update branch still `SET @grade_entry_id = @enrollment_id;` instead of the existing grade entry ID. |

### P2 findings

| ID | Status | Evidence at current HEAD |
|---|---|---|
| P2-01 | **STILL OPEN** | `tests/Feature/ExampleTest.php` + `tests/Unit/ExampleTest.php` still present; no concurrency/CSRF/XSS/coverage test files found; `activeSession` duplicated in 12 test files; `tests/TestCase.php` empty (no DB-name guard); no coverage config. |
| P2-02 | **CHANGED — NEEDS RE-AUDIT** | `scripts/ci.ps1` fixed in `b6e9d05` — all 5 steps now run (verified pass). **Still open**: no `.github`/CI runner; hard-coded sqlcmd path; missing sqlcmd logs "skipping restore" and returns success (L66-67); no npm audit/build step; `browser-smoke.ps1` L86 checks only file size > 5000, no content assertions/auth pages. |
| P2-03 | **STILL OPEN** | `.agents` + `.claude` both exist; `AGENTS.md`/`CLAUDE.md` identical; no `LICENSE`, no `SECURITY.md`; `.env.example` `APP_DEBUG=true`, `SESSION_ENCRYPT=false`, `LOG_LEVEL=debug`; provisioning `01` `CHECK_EXPIRATION = ON` (L15,L24) and sqlcmd `-v` passwords; gate `03` checks existence only (no stale-grant revocation). |
| P2-04 | **CHANGED — NEEDS RE-AUDIT** | Some counts updated to 154/1116 (`FINAL_HANDOVER`, `UAT_MATRIX`, `STAGE_AUDIT`, `README`, `HUMAN_TESTING_GUIDE`). **Still stale**: `SETUP_GUIDE.md:146` "125 tests / 941 assertions", `ROLE_GUIDE.md:108` "WebAuthn JS not built" & `:133` "No malware scan", `UAT_MATRIX.md:47` FR-15 "no issue UI form", multiple historical statements in `DECISION_REGISTER`/`IMPLEMENTATION_STATUS`/`REQUIREMENT_TRACEABILITY` not all labelled historical; Stage-0 docs not marked historical. |
| P2-05 | **STILL OPEN** | `database/seeders/DatabaseSeeder.php` is default Laravel sample referencing non-existent `name` column (`test@example.com`); no synthetic demo seeder; demo/network rehearsal not documented as runbook (parts in SETUP_GUIDE/HUMAN_TESTING_GUIDE). |
| P2-06 | **STILL OPEN** | No `app/Policies`; `AdminUserController` search `LIKE "%{$q}%"` unescaped; no security headers/trusted-proxies config in `bootstrap/app.php`; key config only `v1`; auth/enrollment logic remains in controllers; no constant-time recovery-code check observed. |

**Totals:** 27 STILL OPEN · 3 CHANGED — NEEDS RE-AUDIT (P1-02, P2-02, P2-04) ·
2 BLOCKED — HUMAN/POLICY DECISION REQUIRED (P0-02, P0-11) · 0 findings fully
`ALREADY FIXED — EVIDENCE PROVIDED`. P0-12's route-suppression risk was verified absent in
this baseline, but its required acceptance regression test is missing, so it remains
STILL OPEN.

## 7. Conflicts noticed (not resolved)

1. **HEAD moved**: audit baseline 146/1068 tests at `e42c713`; current 154/1116 at `b6e9d05`
   (one post-audit commit including a critical TOTP step-math fix). The audit's P1-02
   "QR is text-only" is now partially obsolete.
2. **SQL Server edition naming**: audit says "2025 Developer"; actual
   `SERVERPROPERTY('Edition')` is "Standard Developer Edition (64-bit)" — same build
   `17.0.1000.7`.
3. **P0-11 needs Kirby's policy choice**: (a) forbid Administrator creation via UI
   (bootstrap-only) vs (b) second-admin approval + alert — cannot resolve without decision.
4. **P1-03 needs a recorded decision** (raise minimum to 15 + Argon2id vs document deviation)
   before changing hashing; also verify Argon2id availability on this PHP build.
5. **P0-07 unassigned approver fail-closed** changes workflow for sections where
   `program_head_user_id`/`college_dean_user_id` are NULL — conflicts with test fixtures
   that may omit assignments; needs confirmation of intended fail-closed behavior and
   assignment path (Registrar/Admin).
6. **P0-10 session revocation** must not add a table (18-table cap); requires a column/epoch
   approach (e.g. `users.session_epoch`) — a schema migration on existing `users` (still 18
   tables). Existing tests inject only `auth.started_at`/`auth.last_activity_at`;
   fail-closed behavior will require updating test session helpers (not weakening tests).
7. **P0-01**: an earlier temp password (`Bakas-Dev-Temp-2026!`) was shared in chat and dev
   accounts exist in dev DB `bakas`; audit instructs rotating any chat-shared temp password.
   Dev-only DB, but should be rotated/reset after the script is fixed.
8. **Pushing**: audit says no push without explicit authorization; HEAD `b6e9d05` was already
   pushed before the audit; no new commits/push made in Sprint 0.
9. **P0-12 test vs dev-only route**: `_boost/browser-logs` exists only because laravel/boost
   is dev-installed; a route-inventory test must explicitly allow/conditionally exclude that
   dev route rather than failing on it.
10. **Constraints vs Sprint 0 instruction**: audit says "preserve raw output or a dated
    evidence file" while Kirby said "do not modify docs" — evidence was saved **outside the
    repo** (`C:\laragon\tmp\bakas-sprint0-evidence`), repo remained clean until this report
    file was explicitly requested.

## 8. Proposed Sprint A execution plan (dependency order) — plan only, not started

Sprint A scope per audit §3: **P0-01, P0-12, P0-07, P0-08, P0-10, P0-11, P0-03, P0-13,
P1-02, P1-04.**

| # | Finding | Files / procedures likely to change | Failing/regression test added FIRST | Migration / rollback implications | Evidence produced |
|---|---|---|---|---|---|
| A1 | **P0-01** dev-account script containment | `scripts/make-dev-accounts.php`: require `APP_ENV=local`, DB host localhost/127.0.0.1, explicit dev DB allowlist, refuse before connecting; remove `--password` argv (prompt or generate); unique temp password per account; audit row per reset; route through procedures or record audit | New guard test (e.g. `tests/Feature/Stage10/DevAccountsScriptGuardTest.php`): `APP_ENV=production` and non-local host exit non-zero before DB connect; argv password rejected | No schema change; audit row write; rollback = revert script | Test output; local run prepares 4 accounts with distinct temp passwords; guard outputs |
| A2 | **P0-12** route suppression regression test | `tests/Feature/Security/RouteInventoryTest.php` asserting sorted route set + no package login/register/passkey-login routes; allow dev-only `_boost/browser-logs` | The route-inventory test | No migration | Test output; route inventory recorded in docs |
| A3 | **P0-13** caller-supplied `person_key` | `usp_ProvisionUser` (remove caller `@person_key`; always server-generated); check `AdminUserController` call site | Direct `EXEC usp_ProvisionUser` with `@person_key` impossible/fails; UI creates server-generated key; maker-checker tests pass | Procedure `CREATE OR ALTER` (forward-fix); re-run grant gate; rollback = restore prior body | Test output; `PermissionBoundaryTest`; table count still 18 |
| A4 | **P0-03** passkey action/nonce binding | `App\Support\Auth\PasskeyStepUp` (bind nonce+action+target+user+expiry; atomic consume), `Profile\PasskeyController` `confirmOptions`/`confirm` validate all fields + audit rejection | New tests: options for action A then pending switches to B → confirm fails; expired pending rejected; replay rejected; wrong user rejected; normal flow passes | No schema change (session only); rollback trivial | Suite output; audit rows for rejected confirms; negative tests |
| A5 | **P0-07** scope + procedure-level actor checks | `usp_CreateGradeChangeRequest` (requester = section instructor), `usp_RecordGradeChangeDecision` (assigned approver required, NULL fail closed — needs Kirby confirmation), `ChangeQueueController::show`/`EvidenceController::download` scoping, `ConcernController::update` allowed roles/assignment + legal transitions (`usp_UpdateGradeConcernTicket`) | Negative tests first: wrong instructor direct proc call rejected; unassigned approver direct call rejected; cross-scope detail/evidence 403; illegal ticket transition rejected; unauthorized concern responder 403 | Procedure `CREATE OR ALTER` + controllers; rollback forward-fix; re-run gate; fixtures may need explicit approver assignment | Test output; negative-test log; docs updated |
| A6 | **P0-08** atomicity | `usp_ApplyApprovedGradeChange`, `usp_RecordGradeChangeDecision`, `usp_IssueGradeSlip`, `usp_RevokeGradeSlip`, `usp_SaveGradeDraft` (+ audit), Save*/update procedures: require active transaction and non-NULL ledger params (`THROW` before mutating); wrap controller mutations in `DB::transaction`; audit draft saves | Tests first: direct procedure call outside transaction fails with no state change (apply/issue/revoke/decision/draft); forced rollback after first write reverts grade+ledger+audit+slip supersession; draft save writes audit | Procedure updates via `CREATE OR ALTER`; controller transaction wrappers; rollback = forward-fix; direct-procedure tests use no outer transaction | Test output incl. rollback/fault-injection logs; audit assertions; suite re-run |
| A7 | **P0-10** session/account-state | `EnforceSessionPolicy` (fail-closed/init-persist `started_at`; recheck `is_active`, `must_change_password`, staff TOTP enrollment; session epoch), `AuthSession` (pending snapshot binding/revalidation; epoch on login), Login/2FA flows, user procedures to bump epoch (`usp_UpdatePasswordHash`, `usp_ResetUserMfa`, `usp_DisableUserTwoFactor`, `usp_UpdateUserAccount`, etc.), new migration adds `users.session_epoch` | Tests first: missing `auth.started_at` fail closed/initialized; MFA reset kills live session; password reset revokes other sessions; must_change_password/staff TOTP removal ends live session; pending invalidated on account change; update test helper `activeSession` with epoch | New migration `ALTER TABLE dbo.users ADD session_epoch INT NOT NULL DEFAULT(0)`; procedures bump epoch; rollback drops column; table count remains 18; re-run provisioning/gate | Test output; table count 18; migration evidence; docs updated |
| A8 | **P0-11** admin minting — **BLOCKED pending decision** | If (a): remove `ADMINISTRATOR` from `AdminUserController` creation allowlist (bootstrap-only) + view text; if (b): second-admin approval + alert + state; plus temp password never stored in session/old input, audit creation, email/student-number change requires fresh password+TOTP+reason; `usp_ProvisionUser`/`usp_UpdateUserAccount` | Tests first for chosen policy: admin cannot create admin via UI (or dual control enforced); temp password not in session/old input; create audit row; sensitive update requires password+TOTP+reason | Procedure changes if needed; no new tables; rollback forward-fix | Decision recorded in `DECISION_REGISTER.md`; test output; audit assertion |
| A9 | **P1-02** enrollment throttle/atomic/encryption | `FirstFactorEnrollmentController::confirm`, `ProfileSecurityController::confirmTotp` (RateLimiter per user+IP; single `DB::transaction` around secret store → consume step → confirm recovery codes, or one procedure), `.env.example`/session config `SESSION_ENCRYPT=true` | Tests first: brute-force throttle after N attempts; fault-injection retry succeeds/idempotent; session file contains no plaintext secret/recovery codes | No new table; optional combined procedure `CREATE OR ALTER`; config change `.env.example` + tests; rollback forward-fix | Test output; config diff; session-file inspection evidence |
| A10 | **P1-04** login enumeration + audit coverage | `LoginController` (dummy `Hash::check` for unknown email; account + global throttle), `AuditLogger` (pass `ip_address`, `user_agent`, correlation_id — `usp_AppendAuditLog` already accepts these params), missing audit calls (2FA failures, recovery-code use, password reset, TOTP enroll/disable, Admin create/update/MFA reset), `AdminUserController` use injected logger | Tests first: dummy hash check path; audit assertions for each listed event incl. IP/user-agent fields; throttles | No table change; `usp_AppendAuditLog` params already exist; AuditLogger signature backward-compatible; rollback forward-fix | Test output; audit_rows evidence; docs update |

Cross-sprint note: P0-07/P0-08/P0-13 touch the same procedure migration file(s); one finding
per commit, forward-fix only; never rewrite historical ledger data. After Sprint A: full
suite, composer/npm audit, Pint `--test`, route inventory, table count, permission-boundary
re-verification, docs updates, report.

## 9. Risks, blockers, decisions needed before Sprint A

1. **Sprint 0 gate approval**: may I create a **checkpoint branch/commit** from `b6e9d05`
   (local only, no push) before Sprint A?
2. **P0-11 policy decision**: choose (a) **forbid Administrator creation via UI
   (bootstrap-only)** or (b) **two-admin approval + alert**.
3. **P0-07 fail-closed semantics**: confirm that sections with NULL
   `program_head_user_id`/`college_dean_user_id` block decisions (no role-holder fallback)
   and how approvers get assigned (Registrar edit section / Administrator). Also confirm
   legal concern-ticket transitions (OPEN→IN_REVIEW→RESOLVED/CLOSED only?) and who may
   respond.
4. **P0-10 schema addition**: confirm adding a non-table column (e.g. `users.session_epoch`)
   for session revocation is acceptable (18-table cap preserved), and confirm fail-closed
   session middleware for sessions lacking `started_at`/epoch (will update test helpers; no
   weakening of tests).
5. **P1-02 / P2-03 session encryption**: confirm flipping `.env.example`
   `SESSION_ENCRYPT=true` now (may need local `.env`/`.env.testing` alignment; tests use
   array driver).
6. **P1-03** (Sprint E) needs a recorded decision before implementation (15-char min +
   Argon2id vs deviation); not blocking Sprint A but confirm direction early.
7. **P0-02 human ceremony**: blocked on a real authenticator/Windows Hello run (Task 1 of
   `HUMAN_TESTING_GUIDE.md`); TOTP enrollment is now fixed and can be completed first.
   P0-03 automated negative tests can proceed without it.
8. **P0-01 dev account hygiene**: dev DB `bakas` contains the four synthetic accounts and a
   previously chat-shared temp password; after the script fix, rotate/reset dev accounts.
   No production/shared DB involved.
9. **Test DB containment**: `tests/TestCase.php` has no `bakas_test` guard yet; proposal is
   to add the DB-name guard as a first containment step (ties to P2-01) — confirm acceptable
   in Sprint A.
10. **Pushing**: no push/commit during Sprint 0; future commits stay local per audit rule;
    tell me when to push.
11. **P0-12 dev route**: `_boost/browser-logs` appears in vendor routes because laravel/boost
    is dev-installed; the route-inventory test must allowlist/conditionally exclude it.
12. **Pre-existing failure status**: none — baseline suite passes 154/154 (1116 assertions).

## 10. Raw evidence file inventory (`C:\laragon\tmp\bakas-sprint0-evidence\`)

- `tests-baseline.txt` — phpunit summary JSON (154 tests / 1116 assertions / 162,948 ms)
- `routes-except-vendor.txt` (90 routes), `routes-only-vendor.txt` (4 routes)
- `tables-bakas.txt`, `procs-bakas.txt`, `grants-bakas.txt`, `granted-procs-bakas.txt`
- `boundary-select.txt`, `boundary-update.txt`, `boundary-delete.txt`, `boundary-insert.txt`,
  `boundary-appendledger.txt`, `boundary-audit-probe.txt`, `boundary-check.txt`
- `composer-audit.txt`, `npm-audit.txt`, `pint-test.txt`
- `restore-migrate.txt`, `restore-02.txt`, `restore-03.txt`

## Sprint 0 summary

- Repo clean at `b6e9d05` (one commit after audited `e42c713`: TOTP step fix + QR/banners +
  ci.ps1 fix).
- Environment: PHP 8.4.29, Laravel 13.49.0, Composer 2.11.4, Node 24.13.0, SQL Server 2025
  17.0.1000.7 Standard Developer Edition, ODBC Driver 18/17, Apache 2.4.66, Laragon 8.11.
- Test DB `bakas_test` only; `bakas` untouched; baseline **154 passed / 154 tests / 1116
  assertions / 0 failed / 0 skipped**; `bakas_test` restored (18 tables / 27 procedures /
  26 grants).
- Routes 90 app + 4 vendor (no package auth routes); tables 18; procedures 27; 26 EXECUTE
  grants, `usp_AppendLedgerEvent` ungranted; runtime login denied direct DML (Msg 229) and
  internal ledger procedure (Msg 229), granted `usp_AppendAuditLog` works; composer audit
  clean; npm 0 vulnerabilities; Pint `--test` passed.
- Findings: 27 STILL OPEN · 3 CHANGED — NEEDS RE-AUDIT (P1-02, P2-02, P2-04) ·
  2 BLOCKED — HUMAN/POLICY (P0-02 ceremony, P0-11 admin policy) · no finding fully closed.
- No code/schema/procedure/grant/dependency/UI changes, no commit, no push. Evidence at
  `C:\laragon\tmp\bakas-sprint0-evidence\`.

**Status: STOPPED at end of Sprint 0. Awaiting explicit approval for a checkpoint
branch/commit and answers to the decisions in §9 before starting Sprint A.**
