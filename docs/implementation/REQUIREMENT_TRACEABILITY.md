# BAKAS — Requirement Traceability

Date: 2026-12-23. Source: `00_Master_Registry.md` (v1.0) in the handoff package.
Status key: **Not implemented** = no BAKAS code exists yet (Stage 0 skeleton only).
Every row must be updated with real files/routes/tables/tests as stages land; a feature is
complete only when persistence, authorization, validation, audit/ledger effects, error
handling and tests work together (implementation prompt §6, Stage 10).

## Functional requirements

| ID | Requirement | Planned module (registry) | Main tables | Planned evidence | Status |
|---|---|---|---|---|---|
| FR-01 | Authenticate user, protected session | Authentication | users | Login/session security tests | Implemented (recorded limitations — Stage 3) |
| FR-02 | Enroll and enforce staff MFA | MFA and Passkey Assurance | users | Staff blocked pre-TOTP tests | Implemented server-side (recorded limitations — Stage 3) |
| FR-03 | Admin account management (no grade privileges) | User Administration | users, audit_logs | Allowlist/anti-escalation tests | Implemented (recorded limitations — Stage 3) |
| FR-04 | Departments, terms, subjects, sections | Academic Structure | academic_departments, academic_terms, subjects, class_sections | CRUD/uniqueness/scope tests | Implemented (recorded gaps — Stage 4) |
| FR-05 | Enrollments and rosters | Enrollment and Roster | enrollments | Duplicate/cross-section tests | Implemented (Stage 4) |
| FR-06 | Versioned course grading formula | Gradebook and Formula Engine | grade_formula_versions | Weight=100.00 + immutability tests | Implemented (Stage 5) |
| FR-07 | Component scores, provisional grade | Gradebook and Formula Engine | grade_entries | Bounds + conversion-boundary tests | Implemented (ROUND_HALF_UP policy pending — Stage 5) |
| FR-08 | Submit/lock grade sheet with attestation | Submission and Attestation | grade_entries, grade_ledger, ledger_head | Atomicity/MFA/lock tests | Implemented (Stage 6) |
| FR-09 | Request justified grade correction | Change-of-Grade Workflow | grade_change_requests | Route-window/prohibition tests | Implemented (Stage 7) |
| FR-10 | Program Head recommendation (pre-deadline) | Academic Approval | grade_change_approvals | Scope/separation tests | Implemented (Stage 7) |
| FR-11 | College Dean approval (pre-deadline) | Academic Approval | grade_change_approvals | Fresh-TOTP/independence tests | Implemented (Stage 7) |
| FR-12 | VPAA post-deadline decision | Academic Approval | grade_change_approvals | Intake-cutoff/fresh-TOTP tests | Implemented (Stage 7) |
| FR-13 | Apply fully approved correction | Grade Application | grade_entries, grade_ledger | Transaction/rowversion/ledger tests | Implemented (GRADE_CHANGE_APPROVED now emitted on final approval; `totp_action_hash` binding NULL) |
| FR-14 | Student sees own grades/history | Student Grade Portal | grade_entries (scoped) | IDOR/ownership tests | Implemented (Stage 8) |
| FR-15 | Issue term grade slip | Grade Slip Service | grade_slips | One-current-valid-slip tests | Implemented (slip-issue form at `/registrar/slips`; re-downloads include watermark/completeness + verify URL/QR from encrypted token, Batch E-2.2) |
| FR-16 | Public slip verification | Public Verification | grade_slips (hash only) | Disclosure/rate-limit tests | Implemented (SEAIT/Privacy approval pending — Stage 8) |
| FR-17 | Grade concerns | Concern Ticketing | grade_concern_tickets | Ownership/no-grade-mutation tests | Implemented (Stage 8) |
| FR-18 | Deadlines / INC-DR tracker | Deadline and Incomplete Mark Tracker | class_sections, grade_entries | No-invented-INC-policy tests | Implemented alert-only (Stage 10 addendum; no INC completion policy invented) |
| FR-19 | Ledger verification + reconciliation | Integrity Ledger | grade_ledger, ledger_head | Chain/current-state mismatch tests | Implemented (100k-event scale bench + batched reconciliation, Batch E-3.1) |
| FR-20 | Audit events + restore evidence | Security Monitoring and Recovery | audit_logs | Read-only audit + restore drill | Implemented (native backup/drop/restore drill re-tested Batch E-3.4; see DEPLOYMENT_CHECKLIST.md) |

## Non-functional requirements

| ID | Quality | Target (registry) | Status |
|---|---|---|---|
| NFR-01 | Performance | Page ≤2s @10 concurrent; 100k ledger verify ≤30s on recorded hardware | **Not measured** (no load/scale test) |
| NFR-02 | Availability/recovery | Encrypted restore drill; RPO ≤24h, RTO ≤4h (prototype) | Partial — local encrypted backup + VERIFYONLY + disposable restore executed (BACKUP_RESTORE_DRILL.md); RPO/RTO not measured; off-host restore not executed |
| NFR-03 | Integrity | Grade mutation + ledger append atomic | Verified by tests (GradeSubmissionTest, GradeChangeWorkflowTest) |
| NFR-04 | Confidentiality | No cross-student access | Verified by ownership/403 tests (Stage8, Instructor, Auth suites) |
| NFR-05 | Authentication | Staff password+TOTP; action-bound passkey for high-risk ops | Implemented server-side (TOTP + one-use step-up markers) + WebAuthn ceremony JS (`public/js/passkey-ceremony.js`); real Windows Hello enrollment + action-bound step-up executed in dev synthetic UAT 2026-12-30/31 (`DECISION_REGISTER #77`); formal SEAIT sign-off pending |
| NFR-06 | Usability | Keyboard-operable, visible labels/errors, no color-only meaning | Static scan + C-2/P2-06: human status labels/badges, destructive confirmations, aria-current nav, skip link, aria-invalid/aria-describedby form errors; Sprint D 0b browser smoke content assertions + 23-page axe-core pass (0 violations); manual keyboard/screen-reader audit completed 2027-01-01 (Task 5, `DECISION_REGISTER #80`) |
| NFR-07 | Accessibility | Aim WCAG 2.2 AA; no claim without measurement | Partial — automated axe-core 4.12.1 pass on 23 pages (0 violations/0 incomplete), extended Task 5 pre-pass (38 audits, 0 violations after landmark fix), static improvements, and manual NVDA/Narrator + keyboard audit with both follow-up fixes re-checked by the tester on dev `localhost:8000` 2027-01-01 (Task 5 complete); **no formal WCAG 2.2 AA certification claim** |
| NFR-08 | Maintainability | Thin controllers, services/policies, migrations, tests | Implemented - domain services + `UserPolicy`/documented authorization equivalent; 454 tests; Pint + PHPStan level 5 passed |
| NFR-09 | Compatibility | Edge/Chrome; responsive from 360px | Partial — viewport meta + responsive CSS via Vite app.css; browser smoke (content assertions, screenshots) run locally; no automated browser-rendering suite in CI |
| NFR-10 | Scalability | Synthetic targets: 10k students, 1k sections, 100k grade events, 1M audit events | **Not tested** |
| NFR-11 | Privacy | Synthetic data; no public grade-list disclosure | Verified — synthetic data only; public verify returns validity only |
| NFR-12 | Security | OWASP Top 10:2025 / ASVS 5.0.0 as checklists; no certification claim | Partial — boundary/redaction/log-redaction checks executed; no formal ASVS audit |

## Security controls (from blueprint/prompt §7)

Server-side authn/authz/scope/ownership/validation on every route; IDOR, privilege-escalation,
CSRF, XSS, SQLi, upload, mass-assignment negative tests; TOTP replay, recovery-code reuse,
session fixation, passkey replay/expiry tests; person-level maker-checker (`person_key`);
direct-SQL and stored-procedure permission negative tests; ledger tamper/concurrency tests;
slip forgery/disclosure tests. **Implemented progressively in Stages 3–10 with executed
evidence recorded per stage (see stage sections below and Requirements tables above).**

## Stage 2 schema status (2026-12-24)

Schema and least-privilege baseline exist; **no application-level requirement is implemented**.
Tables exist, but the 25 caller-facing business procedures are still pending, so every
FR row above stays **Not implemented** until its service, route, authorization and tests land.
Resolved in Stage 3 — see Stage 3 auth status below.

- Migrations (16 files, dependency order): `2026_12_24_000000_create_password_reset_tokens_table.php`
  (framework table), `000001_create_academic_departments`, `000002_create_users`,
  `000003_create_academic_terms`, `000004_create_subjects`, `000005_create_class_sections`,
  `000006_create_enrollments`, `000007_create_grade_formula_versions`, `000008_create_grade_entries`,
  `000009_create_grade_change_requests`, `000010_create_grade_change_approvals`,
  `000011_create_grade_slips`, `000012_create_grade_concern_tickets`, `000013_create_grade_ledger`,
  `000014_create_ledger_head`, `000015_create_audit_logs` — plus
  `2026_12_24_133259_create_core_ledger_audit_procedures.php` (internal `usp_AppendLedgerEvent`,
  owner-executed `usp_AppendAuditLog`). Verified on SQL Server 2025: 17 physical tables
  (15 application + `migrations` + `password_reset_tokens`), 33 FKs, 26 CHECK constraints,
  3 filtered unique indexes, 11 `rowversion` columns.
- `tests/Feature/SchemaTest.php` (5 tests, pass via RefreshDatabase on `bakas_test`): table
  list/count 17, `ledger_head` singleton row, filtered unique indexes present, `role_code`
  CHECK rejects an unknown role, `entry_state`/`mark_type` remain separate concepts.
- `tests/Feature/PermissionBoundaryTest.php` (7 tests, pass): runtime login may SELECT the 15
  business tables only; INSERT/UPDATE/DELETE denied; internal `usp_AppendLedgerEvent` EXECUTE
  denied; owner-executed `usp_AppendAuditLog` writes through the ownership chain; forbidden
  sensitive keys in `details_json` rejected; grant gate throws when procedures are missing;
  PDO sqlsrv session runs with QUOTED_IDENTIFIER=1 and ANSI_NULLS=1.
- FR-01 … FR-20: **Not implemented at application level** (tables exist; business procedures
  and all application layers are pending). NFR rows unchanged.

## Stage 3 auth status (2026-12-24)

Framework security packages installed: laravel/fortify 1.45.0, laravel/passkeys 0.3.1,
bacon/bacon-qr-code 3.1.1 (composer audit clean). config/fortify.php features emptied,
home='/dashboard'; Fortify/Passkeys package login/passwordless passkey routes suppressed via
Fortify::ignoreRoutes()/Passkeys::ignoreRoutes()/Passkeys::useUserModel(User::class) in
AppServiceProvider::register(). Passkeys migration `2026_12_24_140817_create_passkeys_table.php`
is the 18th physical table (cap reached). User model: PasskeyAuthenticatable + Fortify
TwoFactorAuthenticatable, rememberTokenName='', CREATED_AT/UPDATED_AT = *_utc.
View layer: resources/views/layouts/auth.blade.php + auth/{login,first-login-password,
first-factor-enrollment,first-factor-enrollment-acknowledge,two-factor-challenge}.blade.php +
dashboard.blade.php (plain HTML5, no @vite/CDN; visible focus, role=alert error boxes,
autocomplete attributes).

- FR-01 Authentication + protected session: **Partial** (Stage 3). Login flow implemented
  (routes /login, /logout, /dashboard; middleware EnforceSessionPolicy: idle 30 min,
  absolute lifetime 8h staff / 12h student non-sliding; generic invalid-credentials error,
  inactive account rejected, rate limit after 5 failures, idle/absolute timeouts log out,
  logout invalidates session). Evidence: tests/Feature/Auth/LoginFlowTest.php (16 tests,
  part of 41 passed / 212 assertions full suite).
- FR-02 Enroll and enforce staff MFA: **Partial** (Stage 3). Staff TOTP enrollment, challenge,
  replay protection via usp_ConsumeTotpStep, recovery code single-use, first-login password
  change implemented. Passkey step-up remains pending (routes suppressed).
- FR-03 Admin account management: **Partial** (Stage 3). Procedures usp_ProvisionUser and
  usp_UpdateUserAccount implemented (role allowlist, must_change_password=1, anti-self-escalation,
  last-admin lockout, duplicate email check) plus tests/tests/Feature/UserAccountProceduresTest.php
  (10 tests). Admin UI/routes remain pending.
- FR-04 … FR-20: **Not implemented at application level** (backing tables and save procedures
  exist from Stage 2/3D, but no screens, routes, policies, or application-layer tests yet).
  NFR rows unchanged.

## Stage 4 status (2026-12-24)

Role middleware app/Http/Middleware/EnsureUserHasRole.php; alias 'role' registered in bootstrap/app.php.
Registrar routes guarded by middleware ['auth','session.policy','role:REGISTRAR'] under prefix /registrar (name
prefix registrar.):

- Departments: index/store/update via app/Http/Controllers/Registrar/DepartmentController.php → usp_SaveAcademicDepartment (audit DEPARTMENT_SAVED).
- Terms: index/store/update via TermController → usp_SaveAcademicTerm (audit TERM_SAVED; created_by set; ends_on >= starts_on).
- Subjects: index/store/update via SubjectController → usp_SaveSubject (audit SUBJECT_SAVED; units 0.01–999.99).
- Sections: index/store/update via SectionController → usp_SaveClassSection (audit SECTION_SAVED; late_change_cutoff_utc >= grade_submission_deadline_utc; UTC-normalized datetime-local inputs).
- Enrollments: GET/POST/PATCH under sections/{section}/enrollments → usp_SaveEnrollment (audit ENROLLMENT_SAVED; roster page; status update).

Server-side validation: required/max lengths, enum statuses, exists checks, ordering comparisons, duplicate-code handling as field
validation errors from procedure exceptions. Missing records → 404. No delete endpoints exist anywhere.

Views: resources/views/registrar/{departments,terms,subjects,sections}/index.blade.php + sections/enrollments.blade.php (plain HTML
extending layouts.app, inline forms with @csrf/@method('PATCH'), UTC note for deadlines); layouts/app.blade.php adds Registrar-only nav
links (Departments, Terms, Subjects, Sections).

Tests: tests/Feature/Registrar/AcademicStructureTest.php — 8 tests (non-registrar 403 for STUDENT/INSTRUCTOR/ADMINISTRATOR; index pages
render empty and with data; create+update+duplicate-code rejection + audit DEPARTMENT_SAVED; term create+update+invalid date range rejected +
created_by set; subject create+duplicate rejected; section create + roster + add enrollment + duplicate/non-student rejection + enrollment status
update; cutoff-before-deadline rejected). Full suite php artisan test --compact → 66 passed, 368 assertions; Pint passed. bakas_test
re-migrated + permissions + gate re-run after tests.

Known gaps recorded in IMPLEMENTATION_STATUS.md: section-change reason capture not implemented (usp_SaveClassSection has no reason parameter);
department deactivation reference checks not implemented (is_active simply updated); no uniqueness checks beyond DB/procedure errors.

FR-06 … FR-20: **Not implemented at application level** (the usp_SaveGradeFormula / usp_SaveGradeDraft procedures exist at the DB layer
from Stage 3D, but the formula engine UI and gradebook screens/routes remain not implemented). NFR rows unchanged.

Stage 3E update (2026-12-24, commit 27b5788): FR-01/02/03 remain Partial but are now more
complete — password reset (/password/email, /password/reset via the Password broker with the
hash persisted through usp_UpdatePasswordHash, generic email response, single-use token), profile
security (/profile/security page + layouts/app.blade.php + PATCH password change via procedure,
recovery-code rotation, student optional TOTP enable/confirm/disable, staff TOTP endpoints
rejected), admin user management (/admin/users index/create/show/update via usp_ProvisionUser /
usp_UpdateUserAccount with fresh-auth current_password + procedure-enforced blocks; MFA reset
with passkey step-up), passkey endpoints + step-up marker service (registration options, store,
ownership-gated delete, confirmation options/confirm for action step-up), and audit logging
(AuditLogger wrapping usp_AppendAuditLog; AuthSession/AuthController/ProfileSecurityController /
PasskeyController audit events). Evidence: tests/Feature/Auth/Stage3CompletionTest.php (17 tests);
full suite `php artisan test --compact` → 58 passed, 308 assertions; Pint passed. Remaining gaps
in Stage 3: WebAuthn browser ceremony JS not built (server endpoints/options exist but no real
authenticator ceremony executed); passkey step-up wired only to admin MFA reset (grade-change
apply / slip revoke wiring deferred to Stages 7–8); session revocation after password reset or
admin MFA reset not implemented (file-backed sessions; 18-table cap); admin role/is_active
changes use current-password confirmation rather than passkey step-up.

## Stage 5 status (2026-12-24)

FR-06 Versioned course grading formula: **Partial** (Stage 5, commit fd724ec).
app/Support/Grades/FormulaEngine.php validates WEIGHTED_COMPONENTS (uppercase unique codes, labels,
maximum_score>0, weights totaling exactly 100.00) via brick/math 1.0.0; raw percentage computed at
internal scale 16 with a single final rounding to scale 8 HALF_UP (no intermediate rounding);
canonical JSON + deterministic sha256 definition hash. Routes under role:INSTRUCTOR:
instructor.sections.formulas.index/.store (GET/POST /instructor/sections/{section}/formulas),
instructor.formula-versions.update (PATCH /instructor/formula-versions/{version}); writes go through
usp_SaveGradeFormula (version_no = max+1, hash stored); update allowed only while locked_at_utc
IS NULL and no SUBMITTED/FINAL entry uses the version (controller + procedure). Views:
resources/views/instructor/sections/{index,formulas,gradebook}.blade.php. Gaps: JSON textarea
formula editor; multiple is_active versions possible (highest version_no picked); locked_at_utc
only checked, never set by the procedure.

FR-07 Component scores, provisional grade: **Partial** (Stage 5). app/Support/Grades/GradeConverter.php
implements SEAIT Table 7-2 bands (1.0: 99.4–100.0 … 3.0: 75.0–75.6; below 75 → 5.0; no 4.0) with
normalize() ROUND_HALF_UP to one decimal ([NEW] tentative, Registrar confirmation pending) and
converter_version 'SEAIT-T7-2-HALFUP-V1'. Instructor draft save (PUT routes
instructor.grade-drafts.store / instructor.grade-entries.update — the former added because grade
entries are created lazily) validates scores 0..max, computes raw → normalized → SEAIT grade via
usp_SaveGradeDraft; INC/DR store NULL numeric fields; assigned-instructor-only (403 otherwise);
cross-section mismatch 404. Evidence: tests/Unit/GradeConversionTest.php (7 tests / 117 assertions —
band boundaries, half-up boundaries 99.349→99.3→1.1, 99.350→99.4→1.0, 74.940→74.9→5.0,
74.950→75.0→3.0, no 4.0, out-of-range rejections); tests/Unit/FormulaEngineTest.php (9 tests / 16
assertions — weights 100.00 accepted, 99.99/100.01 rejected, 33.33/33.33/33.34 accepted, raw
89.00000000, non-terminating 1/3 → 33.33333333, deterministic hash); tests/Feature/Instructor/
GradebookTest.php (9 tests / 86 assertions — role 403s, assigned-instructor-only, formula
create/update/invalid weight, version_no increments, lock after submission, draft 89.00000000/89.0/1.9,
rounding boundaries, INC/DR NULLs, score > max rejected, cross-section 403). Full suite
`php artisan test --compact` → 91 passed, 587 assertions; Pint passed. Bug fixed during Stage 5:
usp_SaveGradeFormula UPDATE branch omitted formula_name (fixed in migration 2026_12_24_150943; dev bakas
refreshed via migrate:fresh + provisioning 02 + gate 03, exit 0).

FR-08 … FR-20: **Not implemented at application level** (grade submission via usp_SubmitGradeSheet is
not wired to UI yet — Stage 6; change workflow procedures exist at DB layer from Stage 3D but no
screens/routes). NFR rows unchanged.

## Stage 6 status (2026-12-24)

FR-08 Submit/lock grade sheet with attestation: **Partial** (Stage 6, commit 8afa2a1).
app/Support/Ledger/: CanonicalJson.php (UTF-8 no BOM, NFC normalization, recursive key sorting,
deterministic canonical bytes), LedgerCrypto.php (domain prefix "BAKAS-LEDGER-V1\n", schema
'BAKAS-LEDGER-EVENT-V1', 32-zero-byte genesis hash, entryHash = HMAC-SHA-256(key, prefix || P32 ||
"\n" || canonical bytes), contentHash = sha256, keys from config('bakas.ledger')),
GradeSubmissionService.php (fresh TOTP verification, one GRADE_SUBMITTED event per draft entry
chained from ledger_head.last_hash, grade_content_hash = sha256(canonical payload), DB::transaction
{ usp_ConsumeTotpStep; usp_SubmitGradeSheet } with usp_AppendLedgerEvent per entry under
UPDLOCK/HOLDLOCK, QueryException → validation errors), LedgerVerifier.php (verifyChain: sequence
continuity, genesis/previous_hash linkage, envelope-metadata agreement, HMAC recompute via stored
key_version, head consistency; reconcileCurrentGrades: current SUBMITTED/FINAL rows vs latest ledger
payload → CURRENT_STATE_MISMATCH; never auto-repairs). Route POST /instructor/sections/{section}/
submit (instructor.sections.submit; role:INSTRUCTOR, assigned instructor only; attestation max 500 +
6-digit TOTP); gradebook view has the submit form when an active formula exists. Submission locks
every DRAFT entry (SUBMITTED + submitted_by/at + last_ledger_sequence + grade_content_hash), appends
one ledger event per entry atomically, updates ledger_head, writes SHEET_SUBMITTED audit row; chained
previous_hash verified across submissions; wrong TOTP / missing attestation / replay rejected with no
ledger changes; unassigned instructor 403. Config: config/bakas.php ledger block; .env.example
LEDGER_HMAC_KEY_* placeholders; generated 64-hex dev keys in gitignored local env only (keys live
outside SQL Server). Evidence: tests/Unit/LedgerCanonicalizationTest.php (6 tests / 12 assertions —
canonicalization, NFC, list order, deterministic HMAC per blueprint formula, sha256 content hash,
unknown key version rejected); tests/Feature/Ledger/GradeSubmissionTest.php (8 tests / 68 assertions
— atomic submit + chain valid + reconciliation clean, second submission chaining, attestation/TOTP
validation, replay rejected, unassigned 403, draft lock, tampered canonical bytes → chain invalid,
tampered head → head_consistent false, tampered grade row → reconciliation mismatch, no auto-repair).
Full suite `php artisan test --compact` → 105 passed, 667 assertions; Pint passed; bakas_test
restored + provisioning + gate exit 0. Gaps: ledger verification UI routes (/registrar/ledger/verify,
/auditor/ledger/verify) not implemented (Stage 9; service exists); dev HMAC keys in local gitignored
env, production must use deployment secrets, key rotation not exercised; 'BAKAS-LEDGER-EVENT-V1' is a
[NEW] naming choice; GRADE_CHANGE_APPROVED/APPLIED and slip ledger events pending Stages 7–8; entries
remain SUBMITTED after submission (no invented FINAL release).

FR-09 … FR-20: **Not implemented at application level** (change-workflow, slip and ticket procedures
exist at DB layer from Stage 3D, but no screens/routes/verification UI yet). NFR rows unchanged.

## Stage 7 status (2026-12-24)

FR-09 … FR-13 Change-of-Grade Workflow: **Partial** (Stage 7, commit 71cd6d3).
app/Http/Controllers/Changes/: GradeChangeRequestController (POST
/instructor/grade-entries/{entry}/change-requests → instructor.change-requests.store; assigned
INSTRUCTOR only, 403 otherwise; validates reason_code / reason_text<=2000 / evidence_reference<=500 /
mark_type NUMERIC|INC|DR; NUMERIC proposals computed via FormulaEngine + GradeConverter on the active
formula; calls usp_CreateGradeChangeRequest; policy rejections mapped to validation errors: closed
intake window, INC/DR transitions held, downgrade of passing grade blocked, open request already
exists). ChangeQueueController (queues for PROGRAM_HEAD / COLLEGE_DEAN / VPAA via role middleware;
read-only detail + approval history at changes.show; decision POSTs validate decision /
decision_reason / totp_code, verify fresh TOTP from the encrypted secret, DB::transaction {
usp_ConsumeTotpStep; usp_RecordGradeChangeDecision } with @totp_verified_at_utc = now UTC; errors
mapped for TOTP replay, maker-checker violation, duplicate person decision, not-allowed step;
procedures enforce role/step/scope, person_key independence, one decision per person, one open
request per grade, rowversion snapshot). ChangeApplicationController (registrar.changes.approved
lists APPROVED requests; changes.apply requires the one-use action-bound passkey step-up marker
'registrar.apply_grade_change' (PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE) targeting the request —
without it a pending context begins and a validation error returns; with a verified marker: consume,
build GRADE_CHANGE_APPLIED canonical envelope, HMAC chain from ledger_head, DB::transaction {
usp_ApplyApprovedGradeChange } verifying old_row_version, applying values, appending the ledger event,
superseding valid slips, setting APPLIED, audit; concurrent-ledger and stale-grade errors mapped).
Views: resources/views/changes/{queue,show,registrar-approved}.blade.php; gradebook "Request
correction" details form per locked entry; layouts/app.blade.php role nav links (REGISTRAR "Approved
corrections", PROGRAM_HEAD "Recommendations", COLLEGE_DEAN "Change approvals", VPAA "Post-deadline
decisions"). Evidence: tests/Feature/Changes/GradeChangeWorkflowTest.php (8 tests / 85 assertions —
full PRE_DEADLINE flow request→RECOMMEND→APPROVE→apply with step-up, grade 95.00000000 / 95.0 / 1.4,
GRADE_CHANGE_APPLIED ledger event, chain valid, reconciliation clean; POST_DEADLINE VPAA approve;
closed intake rejected; maker-checker via shared person_key rejected; same person filling two steps
rejected; downgrade of passing grade blocked; INC/DR transitions held; one open request per grade;
wrong TOTP rejected; student 403 on detail; dean 403 on PH queue; instructor 403 on dean queue).
Full suite `php artisan test --compact` → 113 passed, 752 assertions; Pint passed; bakas_test
restored + provisioning + gate exit 0. Gaps: GRADE_CHANGE_APPROVED ledger event not emitted (recorded
in grade_change_approvals + audit_logs; only GRADE_CHANGE_APPLIED reaches the ledger); totp_action_hash
passed NULL; evidence is a text reference only (private uploads Stage 9); WebAuthn browser ceremony
JS pending (marker verified server-side in tests); idempotency via status transitions + filtered index
(no idempotency keys); no SLIP_SUPERSEDED ledger event yet (Stage 8); PH/Dean queue department
fallback vs procedure any-matching-role mismatch noted.

FR-14 … FR-20: **Not implemented at application level** (slip and ticket procedures exist at DB layer
from Stage 3D, but no student portal, concern UI, slip issuance, or public verification yet).
NFR rows unchanged.

## Stage 8 status (2026-12-24)

FR-14 Student sees own grades/history: **Partial** (Stage 8, commit 4b8cfba).
StudentPortalController: GET /student/grades (student.grades.index) and
GET /student/grades/{entry}/history (student.grades.history) are owner-only — 403 for any other
student; GET /student/concerns + POST /student/enrollments/{enrollment}/concerns
(student.concerns.index/.store) owner-only; GET /student/slips + GET /student/slips/{slip}/pdf
(student.slips.index/.pdf) owner-only. Views student/grades/{index,history},
student/concerns/index, student/slips/index; layouts/app.blade.php nav adds STUDENT links
(My grades, Concerns, My slips).

FR-15 Issue term grade slip: **Partial** (Stage 8). barryvdh/laravel-dompdf 3.1.2 (composer audit
clean; no new tables — still 18 tables / 27 procedures). app/Support/Slips/SlipService.php:
snapshot schema 'BAKAS-SLIP-SNAPSHOT-V1' canonical JSON (SUBMITTED/FINAL entries only);
snapshot_hash = sha256(bytes); signature = HMAC-SHA-256(bytes) with a separate versioned slip
signing key (config/bakas.php 'slips' block; SLIP_SIGNING_KEY_* env placeholders; keys in
gitignored local env only); 32-byte random verification token stored only as sha256 hash;
issue() in DB::transaction (TABLOCKX id reservation on grade_slips) calls usp_IssueGradeSlip
(supersedes prior VALID slip, SLIP_ISSUED ledger event) and renders the PDF with Bacon QR of the
verify URL — returned once at issuance; revoke() appends SLIP_REVOKED via usp_RevokeGradeSlip in
transaction. Registrar\SlipController: registrar.slips.index, registrar.slips.issue
(application/pdf with token+QR), registrar.slips.revoke requiring the action-bound one-use
passkey step-up marker PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP = 'registrar.revoke_slip'
plus reason, registrar.slips.pdf. Evidence: reissue → prior SUPERSEDED + new VALID v2; issue
returns %PDF; revoke without step-up blocked, with verified marker → REVOKED + ledger event,
chain valid (3 events).

FR-16 Public slip verification: **Partial** (Stage 8). SlipVerificationController: public
GET /slips/verify/{token} (slips.verify.show) and POST /slips/verify/{token}/compare
(slips.verify.compare), both throttle:30,1; verify response sets Cache-Control no-store and
Referrer-Policy no-referrer; verify() checks token hash (CONVERT(BINARY(32), ?, 1)), snapshot_hash
and signature, returning only Valid/Superseded/Revoked/Invalid; compare() parses plain-text
"SUBJECT_CODE GRADE" lines against the verified snapshot (seait_grade or normalized % or mark_type)
returning only Match/No match; standalone slips/verify view. Body contains no student name, number
or grades (tested). SEAIT/Privacy Officer approval still required before institutional use.

FR-17 Grade concerns: **Partial** (Stage 8). ConcernController: GET /concerns/{ticket}
(concerns.show) for ticket owner or authorized staff; PATCH /concerns/{ticket} (concerns.update)
for INSTRUCTOR assigned to the section / REGISTRAR / PROGRAM_HEAD / COLLEGE_DEAN / VPAA via
usp_UpdateGradeConcernTicket — cannot mutate grades (tested: instructor RESOLVED response sets
resolved_at_utc with grade_entries unchanged). Views concerns/show, student/concerns/index.

Evidence: tests/Feature/Stage8/SlipsAndPortalTest.php (5 tests / 68 assertions — ownership 403s,
concern owner-only + no grade mutation, issue/verify/compare/reissue/revoke flows, no-store +
referrer-policy headers, minimal public disclosure, %PDF output, HTTP issue route, registrar 403
for students). Full suite `php artisan test --compact` → 118 passed, 820 assertions; Pint passed;
bakas_test restored + provisioning + gate exit 0. Gaps: WebAuthn browser ceremony JS pending;
PDF/QR tested only at %PDF level (no visual/QR-scan verification); compare is plain-text lines
(no JSON API); re-downloaded slip PDFs omit QR/verify URL (raw token never stored, link delivered
once at issuance); no slip-issue UI form (registry POST route only); slip signing key rotation not
exercised; public disclosure approval pending.

FR-18 … FR-20: **Not implemented at application level** (deadline/INC-DR tracker UI, ledger
verification UI routes, and audit/restore screens remain pending — Stage 9). NFR rows unchanged.

## Stage 9 status (2026-12-24)

FR-19 Ledger verification + reconciliation: **Partial** (Stage 9, commit 8955e1b).
app/Http/Controllers/LedgerAuditController.php: verify() renders LedgerVerifier::report() (chain +
reconciliation) at GET /registrar/ledger/verify (registrar.ledger.verify; role:REGISTRAR) and
GET /auditor/ledger/verify (auditor.ledger.verify; role:AUDITOR). View
resources/views/ledger/verify.blade.php shows chain status (Chain valid / Chain INVALID), events
checked, head sequence, head consistency and an errors list; plus current-grade reconciliation
(entries checked, mismatches table or none) with a note that the page never repairs data —
mismatches are evidence for an authorized investigation. layouts/app.blade.php nav adds REGISTRAR
"Ledger verify" and AUDITOR "Ledger verify".

FR-20 Audit events + restore evidence: **Partial** (Stage 9). securityEvents() lists audit_logs
read-only at GET /auditor/security-events (auditor.security-events; role:AUDITOR) with only
metadata columns, the last IP octet masked with 'x' (192.168.10.55 → 192.168.10.x), user_agent and
details_json omitted, paginated 50. View resources/views/auditor/security-events.blade.php
(read-only redacted table, pagination, empty state, redaction note). Audit event writing itself
has been in place since Stage 2 (usp_AppendAuditLog) and Stages 3–8 (AUTH/USER/DEPARTMENT/TERM/
SUBJECT/SECTION/ENROLLMENT/FORMULA/CHANGE/SLIP/CONCERN/PASSWORD/RECOVERY/PASSKEY events).

Evidence: tests/Feature/Stage9/AuditViewsTest.php (3 tests / 19 assertions — registrar and auditor
verify pages 200 'Chain valid'; instructor 403 on both; registrar 403 on auditor ledger;
reconciliation mismatch reported as 'No ledger event exists for this submitted grade entry.' for a
submitted entry without a ledger event; ledger_head tamper → 'Chain INVALID'; security-events shows
SYNTHETIC_PROBE_EVENT with masked IP 192.168.10.x and does NOT contain the raw IP 192.168.10.55,
user_agent, or details_json; registrar 403 on /auditor/security-events; auditor 403 on /admin/users).
Full suite `php artisan test --compact` → 121 passed, 839 assertions; Pint passed; bakas_test
restored + provisioning + gate exit 0. Remaining Stage 9 items (NOT implemented): private evidence
uploads (allowlisted formats, size limit, randomized names outside webroot, hash, authorized
download route, malware scanning where available); full 24-screen coverage audit +
design-token/accessibility/responsive/keyboard/screen-reader pass; browser rendering tests and
PDF/QR visual checks; SQL Server backup encryption/restore drill with synthetic data;
log-redaction review. FR-18 remains Not implemented (deadline/INC-DR tracker UI).

Evidence uploads (Stage 9 update, 2026-12-24, commit 6439b11): private evidence uploads are now
implemented — GradeChangeRequestController::store accepts an optional evidence_file
(mimes:pdf,jpg,jpeg,png, max:5120 = 5 MB), stores it on local disk under
storage/app/private/evidence (outside the webroot) with a randomized <uuid>.<ext> filename, and
sets evidence_reference to 'ev1:<uuid>.<ext>:<sha256>'; a plain text evidence_reference is still
accepted when no file is uploaded; disallowed extensions/oversize files fail validation with no
grade_change_requests row created. New app/Http/Controllers/Changes/EvidenceController.php serves
GET /changes/{changeRequest}/evidence (changes.evidence.download; auth + session.policy) for the
requester, PROGRAM_HEAD/COLLEGE_DEAN/VPAA/REGISTRAR, or the section instructor (others 403); it
parses the ev1 reference (filename regex ^[0-9a-f\-]{36}\.(pdf|jpe?g|png)$), returns 404 if no
file/reference, re-verifies sha256 before streaming (409 on mismatch), and logs
SECURITY/EVIDENCE_DOWNLOADED. The gradebook correction form now uploads multipart
(enctype="multipart/form-data"; accept .pdf,.jpg,.jpeg,.png; max 5 MB note). Evidence:
tests/Feature/Stage9/EvidenceUploadTest.php (3 tests / 16 assertions — upload → ev1 reference +
file exists + sha256 matches; requester and Registrar download 200; unrelated student 403;
tampered file 409; disallowed .php rejected; 6000 KB PDF rejected with no request row; request
without a file → download 404). Full suite `php artisan test --compact` → 124 passed, 855
assertions; Pint passed; bakas_test restored + provisioning + gate exit 0. This update supersedes
the remaining-items list above: evidence uploads are now implemented; malware scanning remains not
implemented (not available on this machine; not wired). Other remaining items unchanged.

## Stage 10 status (2026-12-25) — final verification and handover: COMPLETE (with recorded limitations)

- Full suite `php artisan test --compact` → **125 passed, 941 assertions** (SQL Server
  `bakas_test`, exit 0); `vendor/bin/pint --dirty --format agent` passed; `composer audit`
  clean; `npm audit` 0 vulnerabilities.
- New Stage 10 UAT drill: `tests/Feature/Stage10/EndToEndWorkflowTest.php` — 1 test / 86
  assertions covering one continuous HTTP lifecycle on a freshly migrated database: Registrar
  structure + enrollment → Instructor formula + draft 89 (`89.00000000`/`89.0`/`1.9`) → submit
  with attestation + fresh TOTP (`GRADE_SUBMITTED` seq 1, chain valid) → student views grade +
  opens concern → instructor resolves without grade change → correction request with private
  evidence upload (`ev1:` reference) + authorized download → Program Head RECOMMEND → College
  Dean APPROVE (fresh TOTP each) → Registrar apply blocked without step-up, succeeds with
  one-use marker → `APPLIED` (95 / 95.0 / 1.4, `GRADE_CHANGE_APPLIED` seq 2, chain valid,
  reconciliation clean) → student history shows both events → Registrar slip PDF stream +
  token-bearing slip → public verify `Valid` + compare `Match`/`No match` → Auditor ledger
  verify `Chain valid` + security events page.
- Disposable empty-database drill executed and recorded in `DISPOSABLE_DB_DRILL.md`: created
  `bakas_drill`; bootstrapped `bakas_migration` DB user; `php artisan migrate --env=migration
  --force` exit 0 → **18 tables / 27 procedures / 20 migrations**; `02_configure_database.sql`
  and `03_grant_application_execute.sql` exit 0 → **26 EXECUTE grants, usp_AppendLedgerEvent
  not granted**; runtime login SELECT allowed, direct UPDATE/DELETE denied (Msg 229), internal
  procedure denied (Msg 229); `migrate:rollback` exit 0 → **1 table (migrations only) / 0
  procedures**; re-migrate + reprovision exit 0 → 18/27/26; `EndToEndWorkflowTest` executed
  against `bakas_drill` (`DB_DATABASE=bakas_drill`) exit 0 (1 passed, 86 assertions);
  `bakas_drill` dropped.
- Docs added/updated: `UAT_MATRIX.md` (automated UAT matrix + controls status + human UAT
  checklist), `SETUP_GUIDE.md` (offline setup incl. fresh-DB principal bootstrap, provisioning,
  testing, backup/restore, env var reference), `ROLE_GUIDE.md` (per-role capabilities/routes),
  `README.md` (project overview replacing Laravel default), this traceability final revision.
- Static accessibility scan (2026-12-25): 31 templates extend `layouts.app` (`<html lang="en">`
  + viewport meta), 109 `<label>` elements, all visible input/select/textarea controls carry an
  `id` matching a label or `aria-label` (dynamic Blade IDs checked by inspection); standalone
  public verify page and auth layout include lang + viewport. **No manual WCAG 2.2 AA /
  screen-reader audit, no browser-rendering test, no PDF/QR visual scan** — recorded open.
- NF-18 (deadlines / INC-DR tracker UI) remains **Not implemented** (deferred; INC/DR stored as
  `mark_type` only; policy `[OPEN]`). **Superseded later on 2026-12-25 (addendum 2): FR-18
  implemented alert-only — see FR-18 table row and `IMPLEMENTATION_STATUS.md` addendum 2.**
- Post-suite restore: `bakas_test` re-migrated (18 tables / 27 procedures) + provisioning 02 +
  gate 03 exit 0 (26 grants).
- Recorded limitations unchanged: WebAuthn browser ceremony JS not built; no malware scanning;
  no cross-device session revocation; `GRADE_CHANGE_APPROVED` ledger event not emitted;
  off-host restore with exported certificate not executed; human UAT not signed off; policy
  gates `[OPEN]` in `DECISION_REGISTER.md` (items 1–50).

## Addendum 5 - 2026-12-25 solo pass (supersedes several "still open" notes above)

- GRADE_CHANGE_APPROVED ledger event implemented (final Dean/VPAA APPROVE, same transaction, inside usp_RecordGradeChangeDecision; workflow and end-to-end tests assert the 3-event chain SUBMITTED->APPROVED->APPLIED). The older "not emitted" notes in Stage 7 and Stage 10 sections are historical.
- Slip issue form + POST /registrar/slips shipped (SlipsAndPortalTest 6 tests).
- Structured formula editor shipped (formula-editor.js + formula-components partial; noscript fallback); server formula contract unchanged.
- Certificate-portability restore drill executed (export cert+key -> drop cert -> verify fails -> re-import -> verify valid -> disposable restore 18 tables / 27 procedures; see BACKUP_RESTORE_DRILL.md).
- scripts/ci.ps1 local CI gate executed exit 0 (Pint test-mode, 143 tests / 1043 assertions, composer audit, test-DB restore, browser smoke).
- Evidence upload scanning wired behind BAKAS_EVIDENCE_SCAN_COMMAND (fail-closed; MALWARE_SCANNING.md); config:cache concurrency mitigation proven (SETUP_GUIDE §7).
- Still open: real-authenticator WebAuthn ceremony, manual screen-reader audit, human UAT sign-off, SEAIT policy gates, true second-host restore, production-rate load testing, totp_action_hash binding, cross-device session revocation, independent CI runner. See DECISION_REGISTER.md items 51-54.

## Addendum 6 - Sprint C Batch C-2 (2026-12-25, branch sprint-c)

- P1-03 password policy: 15-char minimum, Argon2id default (verified supported on PHP 8.4.29), legacy bcrypt verification + rehash-on-login, common-password denylist on set/reset; existing passwords not force-reset. PasswordPolicyTest 5/39.
- P1-01 role dashboards for all 8 roles with per-role scoped widgets, no cross-scope counts, no student draft visibility even as counts, empty states; RoleDashboardScopeTest 13/162.
- P1-09 status presentation: StatusCatalog + status-badge human labels/tones across admin/queue/registrar/changes/security plus student/instructor/tracker/dashboard, destructive-action danger styling + confirmation, skip link, aria-current nav; StatusPresentationTest 5/120.
- P1-10 workflow UX: queues link to review-screen decision panel (no inline per-row forms), separate gradebook attestation review screen, guided passkey step-up flow with automatic resume of the matching protected form, Program Head student-reference masking; WorkflowUxTest 5/93.
- P1-11 frontend foundation: Vite app.css/app.js via @vite in app/auth/public/verify layouts, single design-token source, custom styled pagination, aria-invalid/aria-describedby on form errors; unused Tailwind tooling and bunny fonts plugin removed (hand-written CSS + system fonts per DESIGN.md; Alpine/Lucide not installed); FrontendFoundationTest 4/56; npm run build exit 0.
- Batch end verification: full suite 280 passed / 3774 assertions exit 0 (C-1 baseline 248/3282, +32 tests); composer audit exit 0; npm audit exit 0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18 tables / 27 procedures / 26 EXECUTE grants / append-ledger 0; runtime boundary Msg 229 verified. Evidence in C:\laragon\tmp\bakas-sprint-c-evidence\. No merge/push; dev bakas untouched (hash-basis verification was read-only).
- Still open / not claimed: no screenshots or axe/manual screen-reader/browser-rendering run in C-2 (NFR-07 unmeasured); NFR-01/10 load tests not run; P0-02 human-blocked; [OPEN] policy gates remain.

## Addendum 7 - Sprint D (2026-12-26, branch sprint-d)

- 0a: unassigned-approver queue/dashboard rows labelled "Unassigned approver" with the blocked review link removed (assign Registrar/Administrator first); fail-closed detail 403 unchanged. WorkflowUxTest 24/401 related suites.
- 0b: `scripts/browser-smoke.ps1` DOM content assertions (landing, login/auth, public verify) + optional agent-browser authenticated dashboard/queue flow; run against temporary local server + synthetic `bakas_test` data, 18 checks pass; 21 screenshots and 23-page agent-browser axe-core 4.12.1 audit (0 violations/0 incomplete) in `C:\laragon\tmp\bakas-sprint-d-evidence\ui\`. Manual screen-reader audit not claimed.
- P2-01 test quality: removed default ExampleTests, shared `activeSession()` in TestCase, added CSRF/XSS/Concurrency tests (7 tests), PHPUnit coverage include config (no driver locally, percentage unavailable). P2-02 CI: `.github/workflows/ci.yml` with SQL Server 2022 service container; `ci.ps1` sqlcmd discovery/fail; workflow not executed on GitHub locally. P2-03 hygiene: CLAUDE pointer, LICENSE/SECURITY, safe `.env.example`, env-var provisioning passwords, gate stale-grant revocation. P2-05: guarded idempotent synthetic demo seeder + DEMO_RUNBOOK. P2-06 hardening: UserPolicy + AUTHORIZATION.md equivalent matrix, LIKE escaping, security headers, TRUSTED_PROXIES, constant-time recovery codes, v1/v2 ledger/slip key rotation. P2-04 docs truth pass (this update).
- Batch verification: `npm run build` exit 0; full suite **304 passed / 4083 assertions** exit 0 (baseline 280/3774; -2 ExampleTests +26 new tests); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4 passed; `bakas_test` restored 18 tables / 27 procedures / 26 EXECUTE grants / appender ungranted; runtime boundary Msg 229. Evidence in `C:\laragon\tmp\bakas-sprint-d-evidence\`. No merge/push; dev `bakas` untouched.
- Still open / not claimed: P0-02 real passkey ceremony human-blocked; [OPEN] policy gates unresolved; coverage % unavailable locally; GitHub Actions workflow and Docker SQL container step not executed locally; manual screen-reader/WCAG 2.2 AA audit and human UAT sign-off open; load tests NFR-01/10 not run.

## Addendum 8 - UI/UX Upgrade Batch U-1 Foundation (2026-12-26, branch design/ui-ux-upgrade)

- Tokens v2 in `resources/css/app.css`; self-hosted Inter + Inter Tight woff2 via Vite (offline-safe); Lucide icon component `x-icon` + 77-icon catalog; restyled buttons/inputs/badges/alerts/cards/tables/pagination; status badges/alerts/brand/landing/verify/pagination use icons; `DESIGN.md` updated with computed contrast ratios.
- Evidence: before/after screenshots (login 1280/390, instructor dashboard, admin users) and 24-page axe-core 4.12.1 audit (0 violations/0 incomplete) in `C:\laragon\tmp\bakas-ui-redesign-evidence\`.
- Gate: `npm run build` exit 0; full suite **311 passed / 4467 assertions** exit 0 (baseline 304/4083; +7 UiFoundationTest); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1511; `bakas_test` restored 18/27/26 appender ungranted; runtime boundary Msg 229. No merge/push; dev `bakas` untouched.
- Deferred: U-2 shell/dashboards and U-3 work screens; manual screen-reader audit; P0-02 human-blocked; [OPEN] policy gates untouched.

## Addendum 9 - UI/UX Upgrade Batch U-2 Shell + Dashboards (2026-12-26, branch design/ui-ux-upgrade)

- Shell: collapsible grouped role-filtered sidebar (icon nav, user card, sign-out), sticky topbar (breadcrumbs, title, global search, Ctrl+K command palette with role-filtered commands/keyboard/focus trap), mobile drawer at 390px (overlay, focus trap, Escape, focus restore). No new routes; search is read-only `GET /dashboard?q=` via `GlobalSearch` with role scopes, PH StudentReference masking, escaped LIKE wildcards, no grade values, no audit writes.
- All 8 dashboards rebuilt on U-1 components: icon stat cards with context, one primary action per role, empty states, recent activity limited to visible data (recent slips/attention accounts/recent audit events/queue tables); existing summary data keys preserved.
- Tests: `GlobalSearchScopeTest` 6 (tests-first), `ShellUiTest` 6; StatusPresentationTest nav regex updated for icon/span markup (aria-current count still 1). Gate: build exit 0; full suite **323 passed / 4977 assertions** exit 0 (baseline 311/4467; +12/+510); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18/27/26 appender 0; boundary Msg 229. 45 axe audits all 0/0; before/after 8-role dashboards 1280/390 + palette/drawer/collapsed/search screenshots + keyboard-only log in `C:\laragon\tmp\bakas-ui-redesign-evidence\`. No merge/push; dev bakas untouched.
- Deferred: U-3 work screens (gradebook grid/autosave/live preview, queue/review, list interactions, auth/step-up modals, landing/verify polish, toasts/live regions, autosave tests); manual screen-reader audit; P0-02 human-blocked; [OPEN] policy gates untouched.

## Addendum 10 - UI/UX Upgrade Batch U-3 Work Screens (2026-12-26, branch design/ui-ux-upgrade)

- Gradebook grid (sticky header/student, formula summary, completeness meter, live preview/subtotal, inline validation, keyboard navigation, beforeunload guard, autosave via existing PUT endpoint Saving…/Saved HH:MM); Evidence panel + review guidance; registrar/admin table tools (filter/sort/density/page-size visible rows) + mobile cards; passkey sheet steps/progress/skeleton; TOTP enrollment step indicator; advisory password strength meter; public status meanings/guide; toast/live regions, loading double-submit guard, accessible confirm modal naming the record.
- Tests: `WorkScreensUxTest` 7 (tests-first). Gate: build exit 0; full suite **330 passed / 5143 assertions** exit 0 (baseline 323/4977; +7/+166); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18/27/26 appender 0; boundary Msg 229. 52 axe audits all 0/0; before/after 14 work screens ×1280/390 + interaction log in `C:\laragon\tmp\bakas-ui-redesign-evidence\`. No merge/push; dev `bakas` untouched.
- Deferred: P0-02 human-blocked; manual screen-reader audit; load testing; [OPEN] policy gates untouched; merge/push awaits approval.

## Addendum 11 - E-Series Batch E-1 Formula & Submission Integrity (2026-12-26, branch e-series)

- E-1.1 (`e356877`): formula editor per-component UI (dynamic add/remove/rename, component type, passing threshold, live 100% weight validation, read-only JSON preview; canonical definition JSON/hash unchanged; Node round-trip test).
- E-1.2 (`9cf1bb6`): single active formula per section via atomic deactivation in usp_SaveGradeFormula; locked_at_utc stamped on draft reference; formulas UI shows locked/draft-locked versions read-only.
- E-1.3 (`57d4cac`): usp_SubmitGradeSheet recomputes numeric entries from component scores + entry formula version inside transaction and fails closed on mismatch; section locked against draft saves/autosave/new enrollments after submission; gradebook locked banner + 422 autosave message surfacing; correction flow still works.
- Tests: `FormulaEditorE1Test` + `FormulaActivationE1Test` + `FormulaSubmissionE1Test` 6 tests / 67 assertions (pre-fix evidence 1 pass/5 fail); stale verifier seait fixture corrected. Gate: build exit 0; full suite **336 passed / 5210 assertions** exit 0 (baseline 330/5143; +6/+67); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18/27/26 appender 0 (migrations 25); boundary Msg 229. 6 axe audits all 0/0; before/after screenshots 3 pages ×1280/390 + interaction log in `C:\laragon\tmp\bakas-e-series-evidence\`. No merge/push; dev `bakas` untouched.
- Deferred: E-2/E-3 not started; P0-02 human-blocked; manual screen-reader/UAT; [OPEN] policy gates untouched.

## Addendum 12 - E-Series Batch E-2 Evidence, Slips, Notifications (2026-12-26, branch e-series)

- E-2.1 (`b516044`): evidence scan/quarantine — UNSCANNED visible state from append-only audit events, server-side 423 download guard, Registrar rescan (CLEAN only on pass) and reasoned audited override; infected/unavailable fail closed before persistence.
- E-2.2 (`23b610f`): slip PDF watermark (VALID/SUPERSEDED/REVOKED + SLIP #n) + completeness statement (subject count, term, verify URL) on issued and re-downloaded PDFs; encrypted-token ciphertext column (no new table) restores verify URL/QR on re-download, raw token never stored plaintext; tampered snapshots refused on both re-download routes; public verify unchanged.
- E-2.3 (`c4eeba6`): notification center — items derived from audit/ledger/approvals/slip rows against per-user `notifications_last_seen_at_utc` marker (`usp_MarkNotificationsRead`, grant gate 27); scoped pending decisions, PH masking (no identity/grades shown to any role), bell + list + mark-read persistence; queued email behind default-off flag.
- E-2.4 (`a8bc0d8`): narrow-width wrap for long evidence references (axe 390px fix).
- Tests: `EvidenceQuarantineE2Test` 5 + `SlipPdfCompletenessE2Test` 3 + `NotificationsE2Test` 4 = 12 tests (pre-fix logs retained); stale quarantined-download expectations updated in EvidenceUpload/EndToEnd tests. Gate: build exit 0; full suite **348 passed / 5601 assertions** exit 0 (baseline 336/5210; +12/+391); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 27); boundary Msg 229. 14 axe audits all 0/0; before/after screenshots 7 pages x1280/390 + slip renders + interaction log in `C:\laragon\tmp\bakas-e-series-evidence\`. No merge/push; dev `bakas` untouched.
- Deferred: E-3 not started; P0-02 human-blocked; manual screen-reader/UAT; [OPEN] policy gates untouched.

## Addendum 13 - E-Series Batch E-3 Scale, Coverage, Docs, Deployment Readiness (2026-12-26, branch e-series)

- E-3.1 (`f7669ef`): LedgerVerifier scale fixes — batched latest-event reconciliation, scope-indexed slip-status derivation, chunked scope loads, verifyChain timestamp fast path + 1000-row chunks. 100,003-event disposable benchmark: verify 31.6s -> 18.0s, reconcile 21.886s -> 0.514s (non-gating; script/logs in evidence dir). Characterization tests `LedgerReconcileScaleE3Test` green before and after.
- E-3.2 (`fd94c5c`): parallel grade-sheet submissions concurrency proof (4 processes) added to `ConcurrencyTest`; existing parallel slip issuance + ledger-append serialization proofs retained.
- E-3.3 (`84e00ac`): CI coverage via pcov — text summary + clover artifact upload, no threshold. Exact diff in commit/ci.yml; percentage is reported by the first merge/push CI run (not claimed locally; no local coverage driver).
- E-3.4 (`2433c5e`): `DEPLOYMENT_CHECKLIST.md` (prod env/secrets/scanner duty/key rotation/grant gate 27), sqlsrv consistently 5.14.0 (CI + local verified), tested backup -> drop -> restore -> ledger-verify drill on bakas_test.
- E-3.5 (this commit): docs truth final pass — README/status/traceability current through E-1/E-2/E-3 (351 tests, 28 procedures, 27 grants, notifications/evidence/slip features), historical dated sections superseded where noted, P0-02/UAT/[OPEN] still open.
- Gate: build exit 0; full suite **351 passed / 5641 assertions** exit 0 (baseline 348/5601; +3/+40); composer audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 27); boundary Msg 229. Merge-readiness + dev bakas sync plan reported; no merge/push/sync.
- Deferred: P0-02 human-blocked; manual screen-reader/UAT; [OPEN] policy gates untouched; coverage percentage pending first CI run.

## Addendum 14 - Design Polish V-1 Password Fields and Loading/Assurance (2026-12-27, branch design/polish-v)

- V-1 (`214be7f`): shared `x-password-field` component with one in-field 44px eye/eye-off icon button (aria-label Show/Hide password, aria-pressed, type=button, 52px right padding) used by every password input (login, reset, first-login, account security, admin user detail); loading & assurance system - brand-green indeterminate top progress bar, present-tense button loading labels + spinner + aria-busy/disabled double-submit guard, page-transition overlay after ~600ms (action-specific message; downloads skip), skeleton placeholders for dashboard stat cards/tables/notification lists after ~250ms, searching state + aria-live result count (query not echoed), toast success/error templates with icons, gradebook autosave wording (Saving... / Saved HH:MM / Couldn't save - retry), passkey button busy labels, reduced-motion handling. Presentation/interaction only - no route/schema/procedure/auth/scope/masking/audit changes.
- Tests: `DesignPolishV1Test` 10 tests / 230 assertions (pre-fix 0 passed / 9 failed / 1 error); `FormulaSubmissionE1Test` stale "Save failed" copy assertion updated to "Couldn't save". Gate: build exit 0; full suite **362 passed / 5931 assertions** exit 0 (baseline 352/5701; +10/+230); composer audit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. 28 axe audits all 0/0 (14 changed pages x 1280/390); before/after screenshots + loading states in `C:\laragon\tmp\bakas-polish-v\`.
- Deferred: V-2 and V-3 not started; P0-02/UAT/[OPEN] remain open.

## Addendum 15 - Design Polish V-2 Tables, Human Dates, Numbers (2026-12-28, branch design/polish-v)

- Pre-batch addition + V-2 (`d41be9c`): password strength checklist on every new-password field (required 15-char tip vs guidance tips labelled as recommendations, live check icons, "N of 5 password tips met" aria-live summary, never blocking); human dates everywhere via `x-human-date` (Asia/Manila display, exact Manila+UTC title, relative hints, date-only terms, one timezone note per page; stored values/datetime-local inputs unchanged); per-column decimals (Raw % 2, Normalized % 1, SEAIT grade 1, weights 2); table-wrap regions with sticky-right Actions, column priorities (nowrap codes, truncate+tooltip subjects, right-aligned tabular numbers, wrapping deadline hints), compact table tools, text+arrow sortable headers with aria-sort; row action menus + native dialog modals replacing inline row forms (slip Revoke, registrar Departments/Terms/Subjects/Sections/Roster edits, student Open concern, gradebook Request correction); contextual passkey step-up dialog (auto-opens only when pending, empty status hidden); recovery codes nowrap + Copy/Download .txt/Print with print styles. Presentation/interaction only.
- Tests: `DesignPolishV2Test` 12 tests / 283 assertions (pre-fix 0 passed / 11 failed / 1 error); `StatusPresentationTest` revoke assertion updated to modal/passkey hooks. Gate: build exit 0; full suite **374 passed / 6221 assertions** exit 0 (baseline 362/5931; +12/+290; first run 372/374 with one view-compile flake + the stale assertion, both rerun green, full rerun clean); composer audit exit 1 only from newly published league/commonmark advisory PKSA-xfng-ksst-nh51 (2.11.2 installed; no dependency changes in V-2); npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. 34 axe audits all 0/0 (17 pages x 1280/390); before/after screenshots, dialog states and 29-page table measurements in `C:\laragon\tmp\bakas-polish-v\`.
- Deferred: V-3 not started; P0-02/UAT/[OPEN] remain open; commonmark patch needs separate approval.

## Addendum 16 - Design Polish V-3 Forms, Spacing, Consistency Sweep (2026-12-28, branch design/polish-v)

- Dependency patch (`29eecab`, separate commit): league/commonmark 2.11.2 -> 2.12.0 lockfile-only (composer.json unchanged, laravel/framework requires ^2.8.1) for PKSA-xfng-ksst-nh51; composer audit exits 0.
- V-3 (`d6fb237`): .form-narrow caps single-column forms at 640px (auth forms, registrar create/roster forms); .form-grid two-column label/field grid >=900px on account security, issue-slip, create-user and admin-update forms (strength blocks/notes in field column, buttons span); formula editor name prefill suggestion (subject + section), per-card component-type text removed (shown once in page guidance), Version history heading spacing, sticky total-weight bar; .page-head pattern (title + subtitle + primary action) on key list pages; .empty-state cards replacing bare empty paragraphs; public slip-verify BAKAS brand header; slip PDF footer human Philippine-Time date (render-time only). Presentation/interaction only.
- Tests: `DesignPolishV3Test` 6 tests / 97 assertions (pre-fix 0 passed / 6 failed). Gate: build exit 0; full suite **380 passed / 6318 assertions** exit 0 (baseline 374/6221; +6/+97); composer audit exit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. All-66 after screenshots in `C:\laragon\tmp\bakas-polish-v\v3-after\screenshots\` (repo screenshots/ + zip refreshed), hash-diff vs Kirby's set 60 changed / 6 identical / 0 missing / 0 extra; 28 axe audits all 0/0 (14 pages x 1280/390).
- Deferred: P0-02/UAT/[OPEN] remain open; merge-readiness reported separately, no merge/push/sync.

## Addendum 17 - V-Series Re-Audit Fixes F1-F5 (2026-12-28, branch fix/v-audit-fixes)

- F1-F5 (`343e675`): submit-review roster numbers through NumberFormat; notification email Occurred line humanized (Philippine Time, UTC+8); .page-head completed on gradebook, submit review, ledger verify, notifications, both trackers, roster, grade history, admin user detail and account security; zero-row registrar Departments/Terms/Subjects/Sections/Roster render .empty-state cards (ledger confirmations and unchanged inline notes left as-is); NumberFormat::weight(null) returns an em dash. Accepted trade-offs stand (inline validation alerts, multi-panel primaries, sticky-action scrolling, passkey timing).
- Tests: `DesignPolishAuditFixTest` 4 tests / 69 assertions (pre-fix 0 passed); WorkScreensUxTest roster fixture now enrolls a student. Gate: build exit 0; full suite **384 passed / 6387 assertions** exit 0 (baseline 380/6318; +4/+69); composer audit exit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. 20 axe audits all 0/0 (10 changed pages x 1280/390); screenshots in `C:\laragon\tmp\bakas-polish-v\auditfix-after\`.
- Deferred: P0-02/UAT/[OPEN] remain open; merge-readiness reported, no merge/push/sync.

## Addendum 18 - Docs Truth + CI Badge + Autocomplete Assertions (2026-12-28, branch fix/docs-truth-autocomplete)

- Docs truth: README CI badge at top + current counts (388 tests / 6438 assertions post-batch, latest CI coverage 93.31% lines, merged-state wording), SETUP_GUIDE and HUMAN_TESTING_GUIDE counts, TRACEABILITY NFR-08 (388 tests), DEPLOYMENT_CHECKLIST header counts + 28 migrations + dev-sync list incl. 180300; dated batch records untouched.
- Autocomplete (code commit `a9a3597`): forgot/reset email fields -> `email`, admin-show email gains `email`; all other credential fields already correct (current-password / new-password / username / one-time-code) and now asserted per field.
- Tests: `DocsTruthAutocompleteTest` 4 tests / 51 assertions (pre-fix 1 passed / 3 failed pinpointing badge/counts and the three email fields). Gate: build exit 0; full suite **388 passed / 6438 assertions** exit 0 (baseline 384/6387; +4/+51; first run 387/388 parallel view-compile flake, warm-cache rerun green, full rerun clean); composer audit exit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. No screenshots/axe (docs + invisible attributes only).
- Deferred: P0-02/UAT/[OPEN] remain open; merge-readiness reported, no merge/push/sync.

## Addendum 19 - Production Strengthening S-1 Runtime Hardening (2026-12-29, branch fix/production-strengthening)

- S-1 (`e561ff8`): `/health` readiness semantics (503 + `status: unavailable` when the database is down, 200 healthy, `/up` liveness separate); `SESSION_SECURE_COOKIE=true` explicit in `.env.example` + deployment table with Secure/HttpOnly/SameSite=lax cookie test; HTTPS-only HSTS (`max-age=31536000; includeSubDomains`, never over plain HTTP) + deployment edge note; nonce-based CSP (`script-src 'self' 'nonce-…'`; both inline scripts nonced; `style-src 'unsafe-inline'` remainder documented for dynamic inline style attributes); HUMAN_TESTING_GUIDE CI statement corrected. Password-change session revocation already existed via `session_epoch` + `EnforceSessionPolicy` (P0-10, proven by `SessionPolicyEpochTest`) — not rebuilt.
- Tests: `ProductionHardeningS1Test` 5 tests / 36 assertions (pre-fix 0 passed / 5 failed). Gate: build exit 0; full suite **393 passed / 6474 assertions** exit 0 (baseline 388/6438; +5/+36); composer audit exit 0 (clean; new advisory would stop the batch); npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229. No screenshots/axe (nonce attributes only).
- Deferred: S-2 next; P0-02/UAT/[OPEN] and institutional blockers remain open/out of scope; merge-readiness reported, no merge/push/sync.

## Addendum 20 - Production Strengthening S-2 CI & Supply-Chain Hardening (2026-12-29, branch fix/production-strengthening)

- S-2 (code/CI commit `627ea1e`, then this docs commit on `fix/production-strengthening`, continuing after S-1 `5b3002c`):
  - CI (`.github/workflows/ci.yml`): Microsoft ODBC repo via `packages-microsoft-prod.deb` (replaces manual gpg/list); `sqlsrv-5.13.3` / `pdo_sqlsrv-5.13.3` pin with explicit `phpversion("sqlsrv")` / `phpversion("pdo_sqlsrv")` assertion; `fetch-depth: 0` + pinned `gitleaks` v8.30.1 (SHA-256 verified against `gitleaks_8.30.1_checksums.txt`) scanning full history; `phpstan analyse` step; `scripts/coverage-gate.php coverage.xml` step.
  - `.gitleaks.toml`: default rules (`[extend] useDefault = true`) + allowlist covering only the 7 verified synthetic historical hits (see `DECISION_REGISTER #76`); local scan 119 commits, 0 leaks (negative control confirmed realistic token exits 1).
  - PHPStan/Larastan (`phpstan/phpstan: 2.4`, `larastan/larastan: 3.16`, level 5 in `phpstan.neon`): fixed real missing `use Throwable;` bug in `AdminUserController` (corrupt TOTP ciphertext now returns validation error instead of 500; regression test added), added `User` `@property` docblock, simplified redundant checks in `GradeChangeRequestController` and `CanonicalJson`, dropped redundant `InvalidPasskeyException` catch in `PasskeyController`, switched `HumanDate::relative()` to `CarbonInterface::DIFF_ABSOLUTE`, and baselined 1 upstream `laravel/passkeys` `PasskeyUser::passkeys()` invariance mismatch in `phpstan-baseline.neon`.
  - Coverage gate (`scripts/coverage-gate.php`, 16 critical modules at or below CI run 52479893912 actuals): fixed Clover XML parsing to match PHPUnit's `<package><file><class>` nesting via XPath (`/coverage/project//file/class`) and updated `CoverageGateTest` fixture + cross-platform `proc_open()` runner.
  - Current-state docs updated to 397/6514, CI `5.13.3` pin (vs local Windows `5.14.0+21120`), PHPStan/gitleaks/coverage gate (+ `DocsTruthAutocompleteTest` updated).
- Gate: build exit 0; pint `--test` exit 0; phpstan level 5 exit 0 (0 errors, 1 documented upstream baseline); gitleaks exit 0 (119 commits, 0 leaks); composer audit exit 0; npm audit exit 0; full suite **397 passed / 6514 assertions** exit 0 (baseline 393/6474; +4/+40); `RouteInventoryTest` 4/1575; `bakas_test` restored 18/28/27 appender 0 (migrations 28, users 0, grade_ledger 0); boundary Msg 229 (UPDATE/DELETE/EXEC denied as runtime login, SELECT ok).
- Deferred: CI container run itself awaits push of `main`; P0-02/UAT/[OPEN] and institutional blockers remain open/out of scope. No schema changes; no dev `bakas` sync needed.

## Addendum 21 — Interactive UAT Run + Wrap-Up Batch (2026-12-30/31, branch fix/uat-wrapup)

- Interactive UAT executed in dev `bakas` with synthetic data on 2026-12-30/31 (`HUMAN_TESTING_GUIDE.md` Tasks 1–4; evidence/audit ids/ledger hashes in `DECISION_REGISTER.md` #77, status in `UAT_MATRIX.md`, visual evidence in `VISUAL_VERIFICATION.md` Addendum 18): structure → formula → draft → TOTP-attested submit → concern → correction → PH/Dean TOTP approvals → Registrar passkey step-up apply (grade 1.4) → slip v1 Valid → desktop public verify Valid / compare Match / No match / Invalid → passkey revoke → Revoked. Ledger sequences 1–5 (`GRADE_SUBMITTED`, `GRADE_CHANGE_APPROVED`, `GRADE_CHANGE_APPLIED`, `SLIP_ISSUED`, `SLIP_REVOKED`) all matched `ledger_head`. **P0-02 evidence:** real Windows Hello passkey enrollment + action-bound step-ups completed by the tester (Registrar + Admin passkeys, `last_used_at` stamps, zero `PASSKEY_STEPUP_REJECTED`; browser product not captured because audit `user_agent` is NULL) — not simulated; formal SEAIT UAT sign-off on the deployed HTTPS host remains open.
- Wrap-up fixes (branch `fix/uat-wrapup` from `main @ 64e4b9e`, checkpoint `checkpoint/pre-uat-wrapup`): department parent select optional; submit-review copy + roster table `.table-wrap` + resize-aware scrollable regions; concern legal-transition UI + explanatory validation/procedure-error mapping; scoped nav pending-action badges (>0 only) + Registrar notification → Approved corrections queue + `/changes/{id}` callout; provisioning 03 sequence `UPDATE` grant (THROW 51091 guard; fixes least-privilege `Msg 229` slip issuance) + runtime boundary test + slip form searchable student filter + removed `target="_blank"`; notification bell button + anchored popover (`previewFor` 5 latest, "See all notifications", empty state, Mark all as read, Esc/outside close/focus return, ARIA); HUMAN_TESTING_GUIDE/docs/UAT records; README coverage 93.31% → 93.38%.
- Tests/docs: `UatWrapupBatchTest` 7 tests / 112 assertions (tests-first: 5 failed pre-fix); `PermissionBoundaryTest` runtime-role sequence test (+1/+3); full suite **405 passed / 6629 assertions** (baseline 397/6514; +8/+115); `DocsTruthAutocompleteTest` updated; NFR-05 updated (real ceremony recorded, formal sign-off pending); NFR-08 count updated; NFR-07 remains partial (manual screen-reader audit still open).
- Screenshots/axe: 18 screenshots (1280 + 390) and 18 axe-core 4.12.1 audits on 9 changed states → **0 violations**; 20 incomplete needs-review (18 `aria-valid-attr-value` from axe `controlsWithinPopup` on the required `aria-haspopup`+`aria-controls` bell, 2 `color-contrast` on open-popover 1280 overlay).
- Gate: build exit 0; pint `--test` exit 0; phpstan level 5 exit 0 (0 errors, 1 baseline); gitleaks exit 0 (121 commits, 0 leaks); npm audit exit 0; full suite 405/6629 exit 0 (after rerunning the known `ConcurrencyTest` parallel Blade view-compile flake warm); `RouteInventoryTest` 4/1575; `bakas_test` restored 18 tables / 28 procedures / 27 EXECUTE grants / 1 sequence UPDATE grant / 0 appender grants / 28 migrations / 0 users / 0 grade_ledger; boundary runtime login Msg 229. **Advisory patched after review approval:** initial `composer audit` exit 1 on new medium `spomky-labs/cbor-php` PKSA-mrw2-86qh-r9n4 (reported 2026-12-31T16:28:05 UTC; installed 3.5.0; fixed 3.5.2/3.4.5 within existing `^3.4` transitive constraint); lockfile-only bump to 3.5.2 (`0a547a0`, `composer.json` unchanged), no ignore rule → `composer audit` exit 0 clean.
- Deferred: formal SEAIT UAT sign-off on deployed HTTPS host; Task 5 manual screen-reader/keyboard audit; Task 6 SEAIT policy decisions incl. #78 (password reset for first-login accounts); phone QR scan on reachable URL; production scanner env, off-host restore, load test. No schema changes in batched code; no dev `bakas` sync; report only — no merge/push.

## Addendum 22 — CI Slip PDF Extraction Fix (2027-01-01, branch fix/ci-slip-pdf-extraction)

- CI failure on `main @ b6b3276` (run 53079664629 attempt 1): `SlipPdfCompletenessE2Test::test_redownload_includes_verify_url_qr_slip_number_completeness_and_status_watermark_per_state` failed at "student status watermark" (expected `SUPERSEDED` in extracted PDF text). Investigation (branch from `main`, checkpoint `checkpoint/pre-ci-slip-pdf`): local probe PDFs rendered via `SlipService::renderPdf` show the watermark present in the content stream for all three states, with `SUPERSEDED - SLIP #1` wrapped across TJ operations at 44pt (`SUPERSEDED - SLIP` / `#1`) while `VALID`/`REVOKED` fit one line. The old helper (whole-PDF stream regex + NUL-strip) is brittle against TJ chunk splits and platform font-metric variance. CI rerun attempt 2 on the same commit passed (`OK (405 tests, 6629 assertions)`, coverage gate green; Lines 93.06% (4480/4814)) — confirming non-deterministic extraction brittleness, not a deterministic Linux rendering absence.
- Fix: robust TJ/Tj text extraction in both PDF test helpers (linear `/Length`-based stream scan, Flate decompression, literal-string escapes/balanced parens, hex strings, UTF-16BE/Windows-1252 decoding) plus watermark-specific compact assertions (`<STATUS>SLIP#<id>`, unique to the watermark) — proof strengthened, test not skipped/weakened; watermark font-size 44pt → 36pt in `slips/pdf.blade.php` so SUPERSEDED fits one line with margin.
- Gate: focused test 10/10 PASS; `SlipPdfCompletenessE2Test` + `DesignPolishV3Test` 9/219 PASS; full suite **405 passed / 6636 assertions** exit 0 (baseline 405/6629; +7 assertions); composer audit clean; npm audit 0; Pint passed; PHPStan 0 errors (1 baseline); gitleaks 0 leaks (121 commits); `RouteInventoryTest` 4/1575; `bakas_test` restored 18/28/27 + 1 sequence UPDATE grant / 0 appender / 28 migrations / 0 users / 0 grade_ledger; boundary Msg 229. Docs counts updated to 405/6636 and README coverage to 93.06% (4480/4814).
- Deferred unchanged: formal SEAIT UAT sign-off on deployed HTTPS host (P0-02 dev Windows Hello evidence accepted previously; exact status unchanged); Task 5 screen-reader audit; `[OPEN]` policy gates. Report only — no merge/push.

## Addendum 23 — Task 5 Automated Pre-Pass + Human Audit Fixes (2027-01-01, branch fix/task5-scroll-regions)

- Scope: HUMAN_TESTING_GUIDE Task 5 on branch `fix/task5-scroll-regions` (deployment on hold; no merge/push). Demo-seeded `bakas_test` on :8129 (evidence `C:\laragon\tmp\bakas-task5\`); dev `bakas` (:8000) untouched for the human pass.
- Axe-core 4.12.1 pre-pass: 38 audits (19 unsampled screens × 1280/390) → initial 1 violation (`landmark-unique`, Student Concerns @390: duplicate "Scrollable content" regions), fixed by unique landmark labelling in `initScrollableRegions()` → re-audit 0 violations. Remaining incomplete: 38 × `aria-valid-attr-value` (bell `aria-haspopup` pre-check, required attributes). Focus sweep on 4 key pages: 0 unnamed tabbable elements.
- Human audit follow-up (2027-01-01): Tab order and zoom/360px reported OK; 2 findings fixed: (1) `/registrar/slips` separate "Find student" filter + Student `<select>` combined into one accessible searchable Student combobox (`data-searchable-select`, progressive enhancement over hidden `<select name="student_user_id">`, `overflow: visible` on `.panel:has(.combobox)`, axe 0 violations closed/open @1280 & @390, 36/0 unnamed tabbables); (2) `Escape` / close focus restoration for `details[data-row-menu]` and `<dialog data-app-modal>` (including modals opened from a row menu → menu `<summary>`), verified live alongside bell, command palette, and combobox `Escape`.
- Tests (follow-up): targeted suites **38 passed / 733 assertions** (`UatWrapupBatchTest` + `FrontendFoundationTest` 11/175; `DesignPolishV2Test` + `DesignPolishV3Test` + `StatusPresentationTest` + `DocsTruthAutocompleteTest` 27/558); prior full-suite baseline **405 passed / 6639 assertions** (`FrontendFoundationTest` +3) (`DECISION_REGISTER #80`).
- Deferred unchanged: quick human re-check of the two Task 5 fixes; formal SEAIT sign-off on deployed HTTPS; `[OPEN]` policy gates. Branch local only.

## Addendum 24 — Task 5 Closure (2027-01-01, branch fix/task5-scroll-regions)

- The tester confirmed the quick human re-check of both Task 5 fixes on dev `localhost:8000`
  on 2027-01-01 ("Yes, its done now"): the combined searchable Student combobox on
  `/registrar/slips` and `Escape` focus restoration to the visible trigger (menu `<summary>`
  or opener button). Task 5 (manual screen-reader/keyboard audit) is complete; NFR-06/NFR-07
  rows updated accordingly (still no formal WCAG 2.2 AA certification claim).
- Deferred unchanged: formal SEAIT sign-off on deployed HTTPS; `[OPEN]` policy gates
  (Task 6). Branch local only — no merge/push; deployment remains on hold.

## Addendum 25 — Task 5 Branch Full Gate (2027-01-01, branch fix/task5-scroll-regions)

- Full pre-merge gate on `fix/task5-scroll-regions @ 18e1adf` (6 commits ahead of
  `main @ 05be209`; clean tree): composer audit exit 0; npm audit 0; Pint `--test` exit 0;
  PHPStan 0 errors; gitleaks 8.30.1 exit 0 (134 commits, 0 leaks); `npm run build` exit 0;
  full suite **405 passed / 6643 assertions** exit 0 (baseline 405/6639; +4 from the
  `UatWrapupBatchTest` combobox/focus assertions in `475ea80`); `RouteInventoryTest`
  4/1575; `bakas_test` restored 18 tables / 28 procedures / 27 EXECUTE grants / 1 sequence
  UPDATE grant / 0 appender grants / 28 migrations / 0 users / 0 grade_ledger; boundary
  runtime login `SELECT users` exit 0, `UPDATE ledger_head` / `DELETE users` /
  `EXEC usp_AppendLedgerEvent` denied Msg 229.
- Docs-truth count reconciled 405/6639 → 405/6643 in README, SETUP_GUIDE,
  HUMAN_TESTING_GUIDE, DEPLOYMENT_CHECKLIST and `DocsTruthAutocompleteTest` (historical
  mentions kept). **Merge-readiness: READY** — no merge/push until approved; deployment
  on hold. Deferred unchanged: Task 6 SEAIT answers, formal UAT sign-off on deployed HTTPS.

## Addendum 26 — SEAIT Handbook Alignment (2027-01-01, branch fix/handbook-alignment)

- Branch from `main @ 678a12f` (checkpoint `checkpoint/pre-handbook-alignment`); local only.
  Official SEAIT Student Handbook 2026 reference copy added to the repo at
  `docs/reference/SEAIT-Student-Handbook-2026.pdf` (113 pages, SHA-256 `8814CA5C…B8E56C334`)
  with `docs/reference/README.md`.
- Decision brief revised: **5 answered** by the handbook (#4 §7.1.3 + §7.3 attendance 20% =
  5.0 / no attendance bonus-penalty; #5 §7.3.5 cutoff chain + 2-week cap; #6 §7.3.5(1)–(2)
  downgrade/re-exam prohibition; #7 §7.3.5 Program Head title, delegation open; #10 §7.3.5
  final grade finality), **2 partial** (#2 Table 7-2 authoritative + rounding assumption;
  #3 DR §7.3.1 / GWA §7.3.2 / semestral honors §7.3.4 / Latin honors §10.4 recorded, INC
  open), **4 documented reversible assumptions** (#1, #8, #9, #11). Register gates 1–10 +
  entry #82 updated; Task 6 guide rewritten.
- Code alignment: migration `2027_01_01_000001_handbook_alignment.php` (two-week cutoff cap
  in `usp_SaveClassSection` THROW 51302; handbook-cited THROW 51319 downgrade message in
  `usp_CreateGradeChangeRequest`, stricter block kept); `SectionController` validation +
  error mapping + copy; `GradeChangeRequestController` message. Attendance/GWA/honors: no
  logic exists → docs/copy only.
- Tests: AcademicStructureTest +3 (boundary accept, +1 minute reject, procedure reject) and
  GradeChangeWorkflowTest handbook-citation assertion; fixtures updated. Counts reconciled
  405/6643 → 408/6652; 28 → 29 migrations. Gate results in `IMPLEMENTATION_STATUS.md`;
  no merge/push/dev sync.

## Addendum 27 — Close-Out Evidence Batch (2027-01-01, branch docs/close-out-evidence)

- Branch from `main @ fe05fbe` (checkpoint `checkpoint/pre-closeout-evidence`); synthetic data
  only; no merge/push/dev sync; human-interaction hold respected (remaining-open A–D recorded in
  the refreshed `FINAL_HANDOVER.md`; original Stage 10 snapshot preserved verbatim, refresh
  dated 2027-01-01).
- **Auditor walkthrough + account deactivation (dev `bakas`, synthetic, live HTTP):** temp
  synthetic accounts user_id 9 (AUDITOR), 10 (ADMINISTRATOR), 11 (STUDENT target); auditor
  login (password + TOTP) → `/auditor/ledger/verify` 200 "Chain valid" + `/auditor/security-events`
  200; 5 mutation attempts (POST `/registrar/departments`, POST `/admin/users`, PATCH
  `/admin/users/11`, POST `/registrar/sections`, GET `/admin/users`) all 403, no state change;
  admin PATCH `/admin/users/11` (`is_active=0` + reason + current password + fresh TOTP) →
  `is_active=0`, `session_epoch` 0→1; old target session → 302 `/login` "session is no longer
  valid"; fresh login → generic credentials error; audit rows **115–120** (`LOGIN_SUCCESS`×3,
  `USER_UPDATED`, `ADMIN_USER_UPDATED` `is_active:false`, `LOGIN_FAILED`); ledger chain valid
  (5 events unchanged). Cleanup: accounts 9–11 deactivated (randomized passwords, TOTP cleared,
  `must_change_password=1`); audit rows kept; users 3–8 and slip 1 untouched.
  `UAT_MATRIX.md` item #6 → completed; `DECISION_REGISTER.md` #83.
- **Slip-signing key rotation exercise (dev/test keys only; no production keys exist):** dev
  `bakas` in-memory v2 rotation (v1 retained): slip 1 (v1, REVOKED) → `revoked` before/after;
  v1 removed → `invalid` (fail-closed); new v2 slip in rolled-back tx (`signing_key_version=v2`,
  `version_no=2`) → `valid`; rollback restored counts/head; `seq_grade_slip_id` restarted
  (next=2). `KeyRotationTest` passes; procedure documented in `SETUP_GUIDE.md` §11.
- **`totp_action_hash` binding on GRADE_CHANGE_APPROVED:** new procedure-only migration
  `2027_01_01_000002_totp_action_hash_binding.php` (no table/column change; migrations 29→30);
  `usp_RecordGradeChangeDecision` rejects caller `@totp_action_hash` mismatch (THROW 51354) and
  requires the APPROVE payload `payload.totp_action_hash` to equal the computed hash `0x`
  lowercase hex (THROW 51355); `ChangeQueueController` computes via
  `App\Support\Grades\GradeChangeActionHash`, binds it in payload, passes it to the procedure.
  Tests first: `GradeChangeWorkflowTest` +2 (payload binding; mismatch rejection). Historical
  `GRADE_CHANGE_APPROVED` events leave no `totp_action_hash` field (no backfill; documented).
- **Gate:** full suite **410 passed / 6673 assertions** exit 0 (baseline 408/6652; +2 tests /
  +21 assertions); composer audit exit 0; npm audit 0; npm run build exit 0; Pint exit 0;
  PHPStan 0 errors (`--memory-limit=512M` local); gitleaks exit 0; `RouteInventoryTest`
  4/1575; `bakas_test` restored 18 tables / 28 procedures / 27 EXECUTE grants / 1 sequence
  UPDATE grant / 0 appender grants / **30 migrations** / 0 users / 0 grade_ledger; boundary
  `SELECT users` 0 / `UPDATE ledger_head` + `DELETE users` + `EXEC usp_AppendLedgerEvent`
  Msg 229 exit 1. Docs-truth counts updated 408/6652 → 410/6673 and 29 → 30 migrations
  (`DocsTruthAutocompleteTest` 4/51 pass). Merge-readiness reported separately; dev `bakas`
  sync needs migration `2027_01_01_000002` (procedure-only) — not applied without approval.
