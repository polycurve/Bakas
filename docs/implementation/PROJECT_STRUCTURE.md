# BAKAS — Project Structure (Stage 0 → Stage 10 snapshot)

> **Historical snapshot.** The tree below describes the project at the end of Stage 10
> (details like "no @vite/CDN" and the test list are superseded by Sprint A–D changes:
> Vite-built `resources/css/app.css` + `resources/js/app.js`, `app/Policies/UserPolicy.php`,
> `app/Http/Middleware/SecurityHeaders.php`, `app/Support/Auth/RecoveryCodeMatcher.php`,
> `app/Support/Status/StatusCatalog.php`, `.github/workflows/ci.yml`, `LICENSE`, `SECURITY.md`,
> `docs/implementation/AUTHORIZATION.md`, `docs/implementation/DEMO_RUNBOOK.md`). Current
> state: `README.md`, `IMPLEMENTATION_STATUS.md`, `AUTHORIZATION.md`.

Date: 2026-12-23. Fresh Laravel 13.49.0 skeleton + BOOST tooling. Stage 0 baseline; tree
below updated through Stage 9 (2026-12-24): auth flow, user/account procedures, academic +
grade procedures, 18 physical tables, 27 stored procedures, registrar structure CRUD,
instructor gradebook + formula engine, tamper-evident grade submission + ledger,
grade-correction approval workflow, student portal + grade slips + public verification,
ledger verification + auditor security-event views (Stage 9 partial).

```
C:\laragon\www\Bakas\
├── app/                  Laravel application code
│                         Controllers/Auth/{LoginController,FirstLoginPasswordController,
│                         FirstFactorEnrollmentController,TwoFactorChallengeController,
│                         PasswordResetController}.php + DashboardController;
│                         Controllers/ProfileSecurityController.php;
│                         Controllers/Admin/AdminUserController.php;
│                         Controllers/Profile/PasskeyController.php;
│                         Controllers/Registrar/{DepartmentController,TermController,
│                         SubjectController,SectionController}.php;
│                         Controllers/Instructor/GradebookController.php;
│                         Controllers/Changes/{GradeChangeRequestController,
│                         ChangeQueueController,ChangeApplicationController,
│                         EvidenceController}.php;
│                         StudentPortalController.php; ConcernController.php;
│                         SlipVerificationController.php; LedgerAuditController.php;
│                         Controllers/Registrar/{...existing,SlipController}.php;
│                         Middleware/{EnforceSessionPolicy.php (alias session.policy),
│                         EnsureUserHasRole.php (alias role)};
│                         Support/Auth/{AuthSession,TotpService,SqlRowVersion,
│                         PasskeyStepUp}.php — PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE
│                         = 'registrar.apply_grade_change',
│                         PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP
│                         = 'registrar.revoke_slip'; Support/Audit/AuditLogger.php;
│                         Support/Grades/{GradeConverter,FormulaEngine}.php;
│                         Support/Ledger/{CanonicalJson,LedgerCrypto,
│                         GradeSubmissionService,LedgerVerifier}.php;
│                         Support/Slips/SlipService.php;
│                         Providers/AppServiceProvider.php
├── bootstrap/            app.php / providers.php registration (Laravel 11+ structure)
├── config/               Laravel config + BAKAS config/bakas.php (session/TOTP policy values +
│                         'ledger' block: active_key_version + keys from env LEDGER_HMAC_KEY_* +
│                         'slips' block: active_key_version + keys from env SLIP_SIGNING_KEY_*
│                         (separate key purpose from the ledger HMAC)),
│                         config/fortify.php, config/passkeys.php
├── database/
│   ├── migrations/       16 BAKAS table migrations `2026_12_24_000000..000015` plus
│   │                     `2026_12_24_133259_create_core_ledger_audit_procedures.php`,
│   │                     `2026_12_24_140817_create_passkeys_table.php` (18th physical table),
│   │                     `2026_12_24_142116_create_user_account_procedures.php` (10 procedures),
│   │                     `2026_12_24_150943_create_academic_grade_procedures.php` (15 procedures)
│   │                     (dependency order: password_reset_tokens, academic_departments,
│   │                      users, academic_terms, subjects, class_sections, enrollments,
│   │                      grade_formula_versions, grade_entries, grade_change_requests,
│   │                      grade_change_approvals, grade_slips, grade_concern_tickets,
│   │                      grade_ledger, ledger_head, audit_logs) — adapted to SQL Server
│   │                     and verified on SQL Server 2025: 18 physical tables (15 app +
│   │                      migrations + password_reset_tokens + passkeys)
│   ├── provisioning/     01_create_logins.sql, 02_configure_database.sql (includes passkeys
│   │                     GRANT SELECT,INSERT,UPDATE,DELETE to bakas_application_role),
│   │                     03_grant_application_execute.sql + README.md
│   ├── factories/ seeders/
├── docs/implementation/  Stage reports: ENVIRONMENT_BASELINE, STARTUP_REPORT,
│                         REQUIREMENT_TRACEABILITY, DECISION_REGISTER,
│                         IMPLEMENTATION_STATUS, PROJECT_STRUCTURE, FINAL_HANDOVER,
│                         BACKUP_RESTORE_DRILL, DISPOSABLE_DB_DRILL, UAT_MATRIX,
│                         SETUP_GUIDE, ROLE_GUIDE, VISUAL_VERIFICATION, MALWARE_SCANNING
├── public/               Web root served by Apache (index.php + js/passkey-ceremony.js +
│                         js/formula-editor.js).
│                         No reference
│                         PDFs/DOCX/ZIP copies here — references live outside the webroot.
├── scripts/              browser-smoke.ps1 (headless-Chrome rendering smoke check),
│                         ci.ps1 (local CI gate: Pint test + suite + audit + DB restore + smoke),
│                         make-dev-accounts.php (dev-only synthetic accounts for human testing)
├── resources/            Blade views: layouts/auth.blade.php,
│                         auth/{login,first-login-password,first-factor-enrollment,
│                         first-factor-enrollment-acknowledge,two-factor-challenge,
│                         forgot-password,reset-password}.blade.php,
│                         dashboard.blade.php, layouts/app.blade.php,
│                         profile/security.blade.php,
│                         admin/users/{index,create,show}.blade.php,
│                         registrar/{departments,terms,subjects,sections}/index.blade.php,
│                         registrar/sections/enrollments.blade.php,
│                         instructor/sections/{index,formulas,gradebook}.blade.php
│                         (gradebook includes the "Request correction" details form per
│                         locked SUBMITTED/FINAL entry — multipart/form-data with optional
│                         evidence file upload, accept .pdf,.jpg,.jpeg,.png, max 5 MB),
│                         changes/{queue,show,registrar-approved}.blade.php,
│                         student/grades/{index,history}.blade.php,
│                         student/concerns/index.blade.php,
│                         student/slips/index.blade.php,
│                         concerns/show.blade.php,
│                         registrar/slips/index.blade.php,
│                         slips/{verify,pdf}.blade.php (verify standalone public,
│                         pdf = Dompdf template),
│                         ledger/verify.blade.php (chain + reconciliation report;
│                         never repairs data),
│                         auditor/security-events.blade.php (read-only redacted
│                         audit table: masked IP, no user_agent/details_json)
│                         (plain HTML5, no @vite/CDN); layouts/app.blade.php nav
│                         adds REGISTRAR "Ledger verify" and AUDITOR "Ledger verify"
│                         + "Security events"
├── routes/               web.php etc. — /login GET+POST (login, login.store), /logout POST,
│                         /security/first-login-password GET+POST,
│                         /security/first-factor-enrollment GET + /confirm POST +
│                         /acknowledge POST, /two-factor-challenge GET+POST, /dashboard GET,
│                         /password/email GET+POST (password.request/password.email),
│                         /password/reset GET+POST (password.reset/password.update),
│                         /profile/security GET, /profile/security/password PATCH,
│                         /profile/security/recovery-codes/rotate POST,
│                         /profile/security/totp/enrollment|confirm POST,
│                         /profile/security/totp DELETE,
│                         /profile/security/passkeys/options POST,
│                         /profile/security/passkeys POST | DELETE {passkey},
│                         /profile/security/passkeys/confirm/options POST,
│                         /profile/security/passkeys/confirm POST,
│                         /admin/users GET|POST (admin.users.index/store),
│                         /admin/users/create GET,
│                         /admin/users/{user} GET|PATCH,
│                         /admin/users/{user}/mfa-reset POST,
│                         /registrar GET prefix: departments|terms|subjects|sections
│                         GET/POST + PATCH {id}; sections/{section}/enrollments
│                         GET/POST + PATCH {enrollment},
│                         /instructor GET prefix: sections, sections/{section}/gradebook,
│                         sections/{section}/formulas GET/POST; PATCH
│                         /instructor/formula-versions/{version};
│                         PUT /instructor/grade-entries/{entry};
│                         PUT /instructor/sections/{section}/enrollments/{enrollment}/grade-draft;
│                         POST /instructor/sections/{section}/submit
│                         (instructor.sections.submit — grade sheet submission + ledger),
│                         POST /instructor/grade-entries/{entry}/change-requests
│                         (instructor.change-requests.store — assigned instructor only),
│                         /changes/queues/program-head|college-dean|vpaa GET
│                         (changes.queues.*, role:PROGRAM_HEAD / COLLEGE_DEAN / VPAA),
│                         /changes/{changeRequest}/program-head-decision|college-dean-decision|
│                         vpaa-decision POST (changes.*, fresh TOTP required),
│                         /changes/{changeRequest} GET (changes.show — requester, staff scope,
│                         or section instructor),
│                         /registrar/changes/approved-for-application GET
│                         (registrar.changes.approved),
│                         /changes/{changeRequest}/apply POST (changes.apply — action-bound
│                         one-use passkey step-up 'registrar.apply_grade_change'),
│                         /changes/{changeRequest}/evidence GET
│                         (changes.evidence.download — requester, PROGRAM_HEAD/COLLEGE_DEAN/
│                         VPAA/REGISTRAR, or section instructor only; ev1 reference parsed,
│                         sha256 re-verified before streaming, EVIDENCE_DOWNLOADED audit),
│                         /student GET prefix: grades (student.grades.index),
│                         grades/{entry}/history (student.grades.history owner-only),
│                         concerns (student.concerns.index), slips (student.slips.index),
│                         slips/{slip}/pdf (student.slips.pdf owner-only);
│                         POST /student/enrollments/{enrollment}/concerns
│                         (student.concerns.store owner-only),
│                         /concerns/{ticket} GET (concerns.show — owner or authorized staff)
│                         + PATCH (concerns.update — assigned section INSTRUCTOR / REGISTRAR /
│                         PROGRAM_HEAD / COLLEGE_DEAN / VPAA; cannot mutate grades),
│                         /registrar/slips GET (registrar.slips.index),
│                         POST /registrar/students/{student}/terms/{term}/slips
│                         (registrar.slips.issue — application/pdf with token+QR once),
│                         POST /registrar/slips/{slip}/revoke (registrar.slips.revoke —
│                         action-bound passkey step-up 'registrar.revoke_slip' + reason),
│                         /registrar/slips/{slip}/pdf GET (registrar.slips.pdf),
│                         public /slips/verify/{token} GET (slips.verify.show) +
│                         /slips/verify/{token}/compare POST (slips.verify.compare)
│                         — throttle:30,1, no-store + no-referrer headers,
│                         /registrar/ledger/verify GET (registrar.ledger.verify,
│                         role:REGISTRAR — LedgerVerifier report),
│                         /auditor/ledger/verify GET (auditor.ledger.verify,
│                         role:AUDITOR),
│                         /auditor/security-events GET (auditor.security-events,
│                         role:AUDITOR — read-only redacted audit_logs list,
│                         masked IP, paginated 50)
├── storage/              logs/cache/framework (gitignored runtime dirs) — includes
│                         app/private/evidence (randomized <uuid>.<ext> evidence uploads,
│                         outside the webroot; sha256 recorded in the ev1 reference)
├── tests/                Feature tests: ExampleTest, HealthCheckTest (pass),
                          SchemaTest (5/5 pass RefreshDatabase SQL Server bakas_test),
                          PermissionBoundaryTest (7/7 pass) — boundary + role CHECK + FK
                          constraints + filtered indexes + ownership chain + forbidden keys,
                          UserAccountProceduresTest (10/10 pass, DatabaseMigrations),
                          Auth/LoginFlowTest (16/16 pass — no enumeration, inactive rejected,
                          rate limit after 5 failures, staff TOTP enroll + confirm +
                          acknowledge, TOTP replay rejected, recovery-code single-use,
                          first-login change forces fresh login, timeouts log out),
                          Auth/Stage3CompletionTest (17/17 pass — password reset generic
                          response + token + invalid token; profile page, password change,
                          recovery code rotation, student TOTP enable/confirm/disable,
                          staff TOTP endpoints rejected; non-admin admin-route 403, admin
                          create + temp password + duplicate error, role change requires
                          current_password + self-change blocked, MFA reset blocked without
                          step-up and succeeds with verified step-up; passkey role restriction,
                          registration options JSON, passkey destroy ownership 403/own delete,
                          step-up conflict 409 without pending action; login audit events),
                          Registrar/AcademicStructureTest (8/8 pass — non-registrar 403,
                          index pages empty/with data, department create+update+duplicate
                          rejection + audit DEPARTMENT_SAVED, term create+update+invalid date
                          range rejected + created_by, subject create+duplicate rejected,
                          section create + roster + enrollment add/duplicate/non-student
                          rejection + status update, cutoff-before-deadline rejected),
                          Instructor/GradebookTest (9/9 pass — role 403s, assigned-instructor
                          only, formula create/update/invalid weight, version_no increments,
                          lock after submission, draft 89.00000000/89.0/1.9, rounding
                          boundaries, INC/DR NULLs, score > max rejected, cross-section 403),
                          Unit/GradeConversionTest (7 tests / 117 assertions — Table 7-2 band
                          boundaries, half-up boundaries, no 4.0, out-of-range rejections),
                          Unit/FormulaEngineTest (9 tests / 16 assertions — weights total
                          100.00, invalid components, raw 89.00000000, non-terminating 1/3,
                          deterministic sha256 hash),
                          Unit/LedgerCanonicalizationTest (6 tests / 12 assertions — recursive
                          key sorting, NFC normalization, list order, deterministic 32-byte
                          HMAC per blueprint formula, sha256 content hash, unknown key
                          version rejected),
                          Ledger/GradeSubmissionTest (8 tests / 68 assertions — atomic submit
                          + ledger row + head + audit + chain valid + reconciliation clean,
                          second submission chains previous_hash, attestation/TOTP validation,
                          TOTP replay rejected, unassigned 403, draft lock after submit,
                          tampering canonical bytes → chain invalid, tampering head →
                          head_consistent false, tampering grade row → reconciliation
                          mismatch, no auto-repair),
                          Changes/GradeChangeWorkflowTest (8 tests / 85 assertions — full
                          PRE_DEADLINE flow request→RECOMMEND→APPROVE→apply with one-use
                          step-up marker, grade 95.00000000/95.0/1.4, GRADE_CHANGE_APPLIED
                          ledger event, chain valid, reconciliation clean; POST_DEADLINE
                          VPAA approve; closed intake rejected; maker-checker shared
                          person_key rejected; same person two steps rejected; downgrade of
                          passing grade blocked; INC/DR transitions held; one open request
                          per grade; wrong TOTP rejected; student 403 on detail; dean 403 on
                          PH queue; instructor 403 on dean queue),
                          Stage8/SlipsAndPortalTest (5 tests / 68 assertions — student
                          sees own grades, other student 403 on history, non-student 403
                          on portal, concern create owner-only, instructor RESOLVED with
                          grade_entries unchanged, unrelated instructor 403, student 403
                          PATCH, own slip PDF, issue returns %PDF + SLIP_ISSUED event +
                          chain valid, public verify no-store/no-referrer + no names/
                          numbers/grades, unknown token Invalid, compare Match/No match,
                          reissue SUPERSEDED+VALID v2, revoke step-up gated → REVOKED +
                          SLIP_REVOKED event, HTTP issue application/pdf, registrar 403
                          for students),
                          Stage9/AuditViewsTest (3 tests / 19 assertions — registrar +
                          auditor verify pages 200 'Chain valid', instructor 403 on both,
                          registrar 403 on auditor ledger, reconciliation mismatch
                          'No ledger event exists for this submitted grade entry.',
                          ledger_head tamper → 'Chain INVALID', security-events shows
                          SYNTHETIC_PROBE_EVENT + masked IP 192.168.10.x without raw IP /
                          user_agent / details_json, registrar 403 on security-events,
                          auditor 403 on /admin/users),
                          Stage9/EvidenceUploadTest (3 tests / 16 assertions — upload →
                          ev1 reference + file exists + sha256 matches; requester and
                          Registrar download 200; unrelated student 403; tampered file
                          409; disallowed .php rejected; 6000 KB PDF rejected with no
                          request row; no file → download 404),
                          Stage10/EndToEndWorkflowTest (1 test / 86 assertions — one
                          continuous synthetic term lifecycle via HTTP from Registrar
                          structure/enrollment through gradebook, submit+TOTP ledger,
                          student portal/concern, evidence upload, PH/Dean TOTP decisions,
                          Registrar step-up apply, slip PDF/public verify, auditor views),
                          Stage10/PasskeyCeremonyUiTest (5 tests / 25 assertions — browser
                          WebAuthn registration + step-up hooks on profile/Registrar/Admin
                          pages, script contents),
                          Stage10/SlipPdfQrTest (2 tests — slip PDF embeds QR image XObject
                          with verify URL, none without; visual/decode verified),
                          Stage10/DeadlineTrackerTest (4 tests / 31 assertions — FR-18
                          deadlines + INC register, late flags, role scoping, 403s),
                          Stage10/EvidenceScanWiringTest (5 tests / 16 assertions - scanner
                          disabled/clean/infected/broken/missing-placeholder, fail-closed);
                          updated 2026-12-25: GradeChangeWorkflowTest 8/94 (APPROVED ledger
                          event), SlipsAndPortalTest 6/78 (issue form), GradebookTest 10/92
                          (structured editor), EndToEndWorkflowTest 1/87 (3-event chain))
├── vendor/ node_modules/ Installed dependencies (gitignored) — includes
│                         barryvdh/laravel-dompdf 3.1.2 (composer audit clean;
│                         no migrations added)
├── .env                  LOCAL ONLY (gitignored) — runtime bakas_app_login (least privilege)
├── .env.example          Committed placeholders only (sqlsrv, empty credentials,
│                         LEDGER_HMAC_KEY_V1/LEDGER_HMAC_KEY_VERSION and
│                         SLIP_SIGNING_KEY_V1/SLIP_SIGNING_KEY_VERSION placeholders +
│                         generation note) — tracked; actual dev keys only in gitignored local env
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
