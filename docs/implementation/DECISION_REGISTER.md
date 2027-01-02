# BAKAS — Decision Register

Date: 2026-12-23. Tags per implementation prompt: [OPEN], [UNVERIFIED], [UNTESTED], [NEW].
Nothing below is resolved by this document; implementation must keep gated items gated.

**Authoritative institutional reference (2027-01-01):** SEAIT Student Handbook 2026 —
official copy in the repo at `docs/reference/SEAIT-Student-Handbook-2026.pdf`
(SHA-256 `8814CA5C614A8A863BE097750AE9CFE18966DB436E02F792C593935B8E56C334`). Gates 1–10
above were updated against it (see entry 82); handbook-cited answers are not SEAIT
approvals beyond what the handbook states.

## Mandatory policy/interpretation gates (prompt §5)

1. **[ASSUMPTION — reversible, not a SEAIT decision] 3FA “final approval” vs Registrar
   application.** SEAIT Student Handbook 2026 is silent on authentication ceremonies.
   Passkey step-up is scoped to the high-impact Registrar/Administrator actions (Registrar
   applying a fully approved correction, slip revocation, another user's MFA reset);
   Program Head/College Dean/VPAA academic decisions use fresh TOTP. Security best practice,
   proven in the dev UAT (real Windows Hello); policy-toggleable; no passkeys assigned to
   Dean/VPAA. Institutional confirmation remains optional/welcome.
2. **[PARTIAL — Table 7-2 authoritative (handbook §7.3.1); rounding is an assumption]
   Grade conversion rounding.** Table 7-2 bands (1.0: 99.4–100.0 … 3.0: 75.0–75.6; <75% →
   5.0; passing 75% = 3.0) implemented exactly. The handbook does not state how a raw
   percentage is rounded before band conversion; `ROUND_HALF_UP` to 1 decimal stays a
   documented implementation assumption (converter version `SEAIT-T7-2-HALFUP-V1`; raw % at
   `DECIMAL(12,8)`, normalized % at `DECIMAL(5,1)`). Do not call output official until
   Registrar confirmation.
3. **[PARTIAL — DR/GWA/honors answered by handbook; INC open] INC/DR/GWA/honors.** DR §7.3.1:
   mark for students who officially withdrew within the §4.6.2 duration; carries no bearing
   on academic honors. GWA §7.3.2: only final grades from academic courses incl. NSTP and PE
   (CMO 39 s. 2021); semestral/cumulative weighted average Σ(grade×units)/Σ units; only
   SEAIT-enrolled courses. Semestral honors §7.3.4: President's List 1.000–1.250 no grade
   below 1.5; Dean's List 1.251–1.750 no grade below 2.0; regular load required. Latin
   honors §10.4: Summa 1.000–1.250 (no grade below 1.50), Magna 1.251–1.500 (below 1.70),
   Cum 1.501–1.750 (below 2.00) + eligibility conditions. No GWA/honors logic exists in
   BAKAS (recorded for future implementation only); `includes_in_gwa` flag exists; DR is a
   `mark_type`, not a lifecycle state. INC definition/completion window NOT in the handbook —
   stays open: no invented INC deadline/conversion, no DR reversal via ordinary correction.
4. **[ANSWERED — handbook §7.1.3 + §7.3] Attendance conflict.** Absences (incl. tardiness
   §7.1.1) in ≥20% of total class hours = failing grade 5.0; faculty may exempt exceeding
   absences subject to College Dean approval (§7.1.3). §7.3 forbids any addition/deduction to
   a final grade for co-curricular activities, attendance, or misconduct. Both halves aligned
   in docs/copy; no attendance logic exists or was added.
5. **[ANSWERED — handbook §7.3.5] Correction cutoff.** Pre-deadline: Program Head
   recommends + College Dean approves; post-deadline: VPAA approves; "in no case shall a
   request to change a grade be accepted two (2) weeks after the deadline for grade
   submission." Chain matches. Alignment: cutoff may not exceed submission deadline + 14
   days — enforced in form validation + `usp_SaveClassSection` THROW 51302 (tests, form copy).
   Timely accepted requests remain actionable; no auto-expiry.
6. **[ANSWERED — handbook §7.3.5(1)–(2)] Grade downgrade.** §7.3.5(1): passing grades, once
   encoded, can no longer be downgraded or changed to a failing grade; §7.3.5(2): no
   re-examination to improve a passing grade. The stricter block is kept — any numerically
   worse change to a passing grade rejected with THROW 51319, message now cites §7.3.5(1);
   relaxing to only passing→failing requires SEAIT confirmation. No re-exam feature exists.
7. **[ANSWERED (title/role) — handbook §7.3.5; delegation open] Program Head mapping.**
   Handbook uses "Program Head" (pre-deadline recommending authority) — canonical
   `PROGRAM_HEAD` matches. Scope + independent/delegated approver process not stated in
   handbook — remains open.
8. **[ASSUMPTION — reversible, not a SEAIT decision] Administrator identity proof and
   `person_key`.** Admin creates accounts only from authorized requests/lists (allowlisted
   role/scope, `must_change_password=1`, no public sign-up, no ID scans by default).
   `person_key` immutable, server-controlled, never from browser. Maker-checker uses role +
   `person_key`, not just distinct `user_id`s. No verified identity-linking procedure exists
   yet — held open for SEAIT/Admin; single-account controlled provisioning default.
9. **[ASSUMPTION — reversible, not a SEAIT decision; pending Privacy Officer approval]
   Public grade-slip privacy.** Public verification shows validity status only (Valid /
   Superseded / Revoked / Invalid) plus optional match/no-match; no names, student numbers,
   or grades disclosed; slip number is on the paper slip, not shown publicly; 256-bit
   unguessable token (hash stored). Labeled pending Privacy Officer approval; disabled for
   real records until approved (synthetic data only).
10. **[ANSWERED — handbook §7.3.5] `SUBMITTED` vs `FINAL` lifecycle.** "Once a final grade is
    entered into the system, it is considered final and may not be changed by the faculty
    member concerned without cause" (changes via the grade-change request). Single-step
    `SUBMITTED` aligns as the releasable/final state; no invented release step.
11. **[OPEN] SQL actor trust boundary.** Shared SQL login ≠ human actor. Laravel derives actor
    from session + Policies/Gates; procedures re-check actor/role/scope/state/rowversion as
    defense in depth. SQL Server cannot independently prove the human actor.
12. **[OPEN] 18-table cap.** See STARTUP_REPORT budget review. Skeleton sessions/cache/jobs
    tables would exceed the cap; Stage 2 must adapt/remove them and inspect every package
    migration before installing. Fortify/Passkey table count is [UNVERIFIED] until inspected.

## Stage 0 environment decisions/blockers

13. **[RESOLVED 2026-12-24] SQL Server installed and verified.** SQL Server **2025 Developer**
    (winget `Microsoft.SQLServer.2025.Developer` 17.0.1000.7) — "Successfully installed",
    service `MSSQLSERVER` Running. The SQL Server 2022 SSEI bootstrapper is retired ("This
    version of the installer is no longer supported. Please download again from the download
    site.", FatalActivityException), so 2025 Developer was used; the blueprint does not pin
    a SQL Server version. Configured Mixed Mode (`LoginMode=2`), TCP/IP enabled, port 1433
    listening, `sa` enabled (password from local gitignored `.env`, never printed).
    Connection verified via PHP `sqlsrv` (master -> created `bakas` -> reconnected; `@@VERSION`
    = `Microsoft SQL Server 2025 (RTM) - 17.0.1000.7 (X64)`; 0 user tables) and
    `php artisan db:show` exit 0 (sqlsrv, `bakas`, 127.0.0.1:1433, Username `sa`, Tables 0).
    No migrations run yet. Stage 2+ DB work is unblocked.
14. **[RESOLVED 2026-12-24] ODBC Driver 18 installed; local-dev trust exception recorded.**
    Microsoft ODBC Driver 18 for SQL Server **18.7.1.1** installed via winget; registry lists
    `ODBC Driver 18 for SQL Server`. ODBC 18's default encryption rejects SQL Server's
    self-signed certificate, so the local gitignored `.env` sets
    `DB_TRUST_SERVER_CERTIFICATE=true`. The committed config default remains `'false'` with
    `'encrypt' => 'yes'` (`config/database.php` env lines uncommented; Pint passed).
    **Production must use a trusted certificate**; disabling validation is not a routine fix.
15. **[RESOLVED 2026-12-23] PHP sqlsrv drivers.** Installed official msphpsql 5.14.0
    (`php_sqlsrv_84_ts_x64.dll`, `php_pdo_sqlsrv_84_ts_x64.dll`, SHA-256 verified), enabled
    in `php.ini` (backup kept). Extension load verified in CLI and Apache. Connection still
    [UNTESTED] pending items 13–14.
16. **[RESOLVED 2026-12-24] Session/cache/queue drivers.** `.env.example` uses `file`/`file`/`sync` to protect
    the 18-table cap; confirmed by removal of the skeleton sessions/cache/jobs migrations —
    `database/migrations/0001_01_01_000000_create_users_table.php` now creates `users` +
    `password_reset_tokens` only (sessions table creation/drop removed), and
    `0001_01_01_000001_create_cache_table.php` and `0001_01_01_000002_create_jobs_table.php`
    were deleted. Adapting the skeleton table migrations to the 18-table budget (the 2026-12-23
    item 12 concern) is therefore partly done for sessions/cache/jobs. `users` + `password_reset_tokens` +
    `migrations` = 3 framework-side tables, leaving 12 slots for the 15 application tables —
    see STARTUP_REPORT budget review for reconciliation in Stage 2.
17. **[FIXED 2026-12-23] Stale Laragon PHP profile.** Laragon profile pointed at deleted
    `php-8.3.30`; updated to `php-8.4.29-Win32-vs17-x64` and MySQL to `mysql-8.4.13.1-winx64`
    (backup kept). Verify on next Laragon start.
18. **[UNVERIFIED] Package versions.** Blueprint targets Tailwind 4.3.5 / Vite 8.4.5 /
    laravel-vite-plugin 3.2.2 / Alpine 3.17.6. Actual resolved: Tailwind 4.3.5, plugin 3.2.2,
    Vite 8.4.6. Alpine, Fortify, Passkeys, Dompdf, Bacon QR, Pest: not yet installed —
    each needs metadata/migration/security review before installation (§4.3 gate).
19. **[RESOLVED 2026-12-24] Tests use SQL Server database `bakas_test`, no SQLite.**
    `phpunit.xml` sets `DB_CONNECTION=sqlsrv`, `DB_HOST=127.0.0.1`, `DB_PORT=1433`,
    `DB_DATABASE=bakas_test`; the skeleton SQLite `:memory:` lines were removed. An empty
    SQL Server database `bakas_test` was created via `sqlcmd`. DB credentials/trust are
    inherited from the local gitignored `.env`. `php artisan test --compact` → 3 passed,
    8 assertions (default ExampleTests + HealthCheckTest).
20. **[NEW] Local Laragon vhost `bakas.test`.** Created
    `C:\laragon\etc\apache2\sites-enabled\bakas.conf` (`ServerName bakas.test`,
    `DocumentRoot C:/laragon/www/Bakas/public`), added hosts entry `127.0.0.1 bakas.test`,
    restarted Apache. Verified: `curl http://bakas.test/` → HTTP 200;
    `curl http://bakas.test/health` → `{"status":"ok","app":"BAKAS","database":"ok","time_utc":"..."}`.
    Host config lives outside the repo (Laragon), so it is not versioned.
21. **[NEW/OPEN] Caller-facing procedure bodies/signatures are not specified in the blueprint.** Procedures
    will be implemented per stage as `usp_ProvisionUser … usp_UpdateGradeConcernTicket` (25 procedures;
    with `usp_AppendAuditLog`/`usp_AppendLedgerEvent` that makes 26 total). Until all 26 exist the
    `03_grant_application_execute.sql` gate throws Msg 51090 and blocks EXECUTE on `usp_AppendAuditLog`
    too, so the runtime role stays SELECT-only on the 15 business tables plus CRUD on
    `password_reset_tokens`. The internal `usp_AppendLedgerEvent` is deliberately never granted to the
    application role and requires a caller-owned transaction.
22. **[RESOLVED 2026-12-24] Local credential split.** Runtime login `bakas_app_login` (least privilege;
    SELECT on 15 business tables only), migration login `bakas_migration_login` (db_owner on `bakas`,
    dev only). Local env files `.env` (runtime), `.env.migration` (`php artisan migrate --env=migration`),
    `.env.testing` (PHPUnit, DB `bakas_test`) are gitignored via the `.env.*` pattern with `!.env.example`
    tracked; `BAKAS_SA_DB_PASSWORD` retained locally for sa, never printed or committed.
23. **[NEW] `usp_AppendAuditLog` rejects a conservative forbidden sensitive-key list in `details_json`.**
    FORBIDDEN keys: password, totp, totp_code, secret, two_factor_secret, two_factor_recovery_codes,
    recovery_code, recovery_codes, private_key, session_token, session_id, verification_token,
    raw_token. THROW 51013 on any match. sqlcmd needs `-I` (QUOTED_IDENTIFIER ON) for DML on
    filtered-index tables; PDO sqlsrv session runs with QUOTED_IDENTIFIER=1 and ANSI_NULLS=1 (verified).
24. **[RESOLVED 2026-12-24] auth package config.** Fortify features emptied, Fortify/Passkeys
    package routes suppressed in AppServiceProvider::register (Fortify::ignoreRoutes(),
    Passkeys::ignoreRoutes(), Passkeys::useUserModel(User::class)); package login/passwordless
    passkey routes suppressed; passkeys table is the 18th physical table; remember-me disabled
    (no remember_token column; rememberTokenName='' in User model).
25. **[NEW] session/TOTP policy values in config/bakas.php.** Idle 30 min [PLAN], absolute
    8h staff / 12h student [NEW], pending TTL 10 min, TOTP window 1, recovery codes 8,
    password min 12, 5 failures/15 min.
26. **[NEW] stored procedure conventions.** Parameters use hex strings for binary values
    converted with `CONVERT(BINARY(n), @hex, 1)`; custom THROW codes 512xx (user/auth) and
    513xx (academic/grade); tests needing procedure THROWs use DatabaseMigrations because
    XACT_ABORT ON rolls back RefreshDatabase transactions.
27. **[OPEN] passkey enrollment/step-up integration.** Package actions available; routes
    suppressed; action-bound one-use step-up pending for Registrar apply/slip revoke/Admin
    MFA reset.
28. **[OPEN] remaining Stage 3 items.** Password recovery/reset routes (/password/email,
    /password/reset); /profile/security page + PATCH /profile/security/password + recovery-code
    rotation + optional student TOTP enable/confirm/disable; /admin/users account management
    routes/UI; session revocation of other sessions on password reset/admin MFA reset not
    implemented (file sessions).
29. **[NEW] admin role/active-status change requires current-password confirmation as the
    fresh-authentication step.** Passkey step-up is used for admin MFA reset; admin account
    edits re-verify via current password (fresh-auth) plus procedure-enforced blocks (own
    role/active change, last-admin lockout).
30. **[OPEN] WebAuthn browser ceremony JS not built; passkey step-up server endpoints and the
    one-use step-up marker exist and are tested, but no real authenticator registration/assertion
    ceremony has been executed. Step-up server wiring covers admin MFA reset only; wiring for
    Registrar grade-change application and slip revocation is deferred to Stages 7–8.**
31. **[OPEN] session revocation of other sessions after password reset or admin MFA reset is not
    implemented.** Sessions are file-backed; no DB session table was added because the 18-table
    cap would be breached.
32. **[OPEN] section-change reason capture.** Registry route PATCH /registrar/sections/{section}
    mentions "section/deadline/status changes with reason and audit", but usp_SaveClassSection has no
    reason parameter and the controller/view do not capture a reason; only procedure audit events exist.
    Department deactivation reference checks are similarly not implemented — deactivation simply updates
    is_active.
33. **[NEW] Registrar routes guarded by role:REGISTRAR middleware.** All structure/roster writes go
    through usp_Save* procedures; procedure errors surface as field validation errors; no delete
    endpoints exist (historical records preserved); no uniqueness checks beyond DB constraints/procedure
    errors.
34. **[NEW] added route PUT /instructor/sections/{section}/enrollments/{enrollment}/grade-draft
    (instructor.grade-drafts.store).** Grade_entries rows are created lazily, so a first-time draft
    save needs a route keyed by section+enrollment; the registry listed only
    PUT /instructor/grade-entries/{entry} for updates of existing entries.
35. **[NEW] formula engine decimal conventions.** brick/math 1.0.0 (RoundingMode::HalfUp); raw
    percentage computed at internal scale 16 with a single final rounding to scale 8; converter
    version 'SEAIT-T7-2-HALFUP-V1'. ROUND_HALF_UP to one decimal remains [OPEN]/[NEW] pending
    Registrar confirmation (see gate item 2).
36. **[OPEN] gradebook UI limitations.** Formula editor is a JSON textarea (no per-component dynamic
    UI) — **superseded 2026-12-25: structured component editor (rows + add/remove + weight total
    + JSON preview) implemented in `public/js/formula-editor.js` + `formulas.blade.php` with a
    `<noscript>` JSON textarea fallback; server contract unchanged; test
    `GradebookTest::test_formulas_page_offers_structured_component_editor`**; multiple formula versions can remain is_active=1 and the gradebook picks the highest
    version_no; locked_at_utc is only checked, never set by the procedure; GWA/honors calculation
    deferred (policy pending per blueprint); grade submission wired in Stage 6.
37. **[NEW] ledger envelope conventions.** Schema name 'BAKAS-LEDGER-EVENT-V1'; domain prefix
    "BAKAS-LEDGER-V1\n"; entryHash = HMAC-SHA-256(key, prefix || P32 || "\n" || canonical bytes);
    genesis previous_hash = 32 zero bytes; GRADE_SUBMITTED payload fields grade_entry_id/
    enrollment_id/formula_version_id/entry_state='SUBMITTED'/mark_type/component_scores/
    percentage_raw/percentage_normalized/seait_grade; grade_content_hash = sha256(canonical payload).
38. **[OPEN] ledger verification UI routes not yet built.** /registrar/ledger/verify and
    /auditor/ledger/verify are planned for Stage 9; the LedgerVerifier service (verifyChain +
    reconcileCurrentGrades + report) exists and is tested but has no routes/screens.
39. **[OPEN] ledger key and lifecycle notes.** Development HMAC keys live in local gitignored env
    files (outside SQL Server); production must use deployment secrets; key rotation not exercised in
    tests; GRADE_CHANGE_APPROVED/APPLIED and slip ledger events pending Stages 7–8; grade entries
    remain SUBMITTED after sheet submission (no invented automatic FINAL release per the [OPEN]
    SUBMITTED-vs-FINAL decision, item 10).
40. **[RESOLVED 2026-12-25] GRADE_CHANGE_APPROVED ledger event.** Final approval (College Dean /
    VPAA APPROVE) now seals a `GRADE_CHANGE_APPROVED` event inside the same transaction:
    `usp_RecordGradeChangeDecision` gained optional ledger parameters and appends via
    `dbo.usp_AppendLedgerEvent` through the ownership chain (mirroring
    `usp_ApplyApprovedGradeChange`; runtime login still cannot execute the appender).
    RECOMMEND/REJECT append nothing. Payload: change_request_id, grade_entry_id, enrollment_id,
    decision, approver_role_code, mark_type, proposed values, entry_state, and — since
    2027-01-01 (item 83) — `totp_action_hash` bound to the approval row's authoritative
    BAKAS-TOTP-ACTION-V1 hash (`0x` lowercase hex); caller/payload mismatch is rejected by the
    procedure (THROW 51354 / 51355). Historical GRADE_CHANGE_APPROVED events have no
    `totp_action_hash` field (no backfill; their approval rows predating P1-06 may be NULL).
    Happy-path ledger is now GRADE_SUBMITTED → GRADE_CHANGE_APPROVED →
    GRADE_CHANGE_APPLIED (verified in GradeChangeWorkflowTest incl. VPAA route, and
    EndToEndWorkflowTest).
41. **[OPEN] change-request evidence is a text reference only** (evidence_reference field; private
    evidence upload with malware scan is Stage 9). WebAuthn browser ceremony JS still not built — the
    step-up marker is verified server-side in tests only.
42. **[NEW] Registrar apply requires the action-bound one-use passkey step-up marker** (action
    'registrar.apply_grade_change' via PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE; the Registrar
    role-action interpretation remains [NEW]/[OPEN] per gate item 1). PH/Dean queue scope falls back
    to department when section.program_head_user_id / college_dean_user_id is NULL, while the
    procedure allows any matching-role actor when unassigned (minor mismatch noted).
43. **[NEW] slip snapshot/signature/token conventions.** Snapshot schema 'BAKAS-SLIP-SNAPSHOT-V1'
    canonical JSON; signature = HMAC-SHA-256 over snapshot bytes with a separate versioned slip
    signing key (config/bakas.php 'slips' block; SLIP_SIGNING_KEY_* env, distinct from the ledger
    HMAC key); 256-bit verification token stored only as a sha256 hash; the PDF with QR/verify URL
    is returned once at issuance — re-downloads omit QR/verify URL because the raw token is never
    stored.
44. **[OPEN] public slip verification disclosure.** Returns validity status only (Valid /
    Superseded / Revoked / Invalid) plus optional match/no-match from plain-text "SUBJECT_CODE
    GRADE" lines; no grades, names, or student numbers are published; throttle:30,1 and
    Cache-Control no-store / Referrer-Policy no-referrer headers. SEAIT/Privacy Officer approval
    (gate item 9) is still required before institutional use.
45. **[OPEN] slip delivery and rendering limitations.** No slip-issue UI form — **superseded
    2026-12-25: `POST /registrar/slips` (`registrar.slips.store`) + "Issue a grade slip" form
    (student + term dropdowns, PDF opens in a new tab) on `registrar/slips/index`; test in
    `SlipsAndPortalTest::test_registrar_can_issue_a_slip_from_the_slips_page_form`**; Dompdf/QR rendering was verified visually + decoded by zxing-cpp and QR is now a GD PNG
    (`VISUAL_VERIFICATION.md`); WebAuthn browser ceremony JS built; slip signing key rotation not exercised; dev signing key in local gitignored env.
46. **[OPEN] Stage 9 remaining items and Stage 10 pending.** Stage 9 (PARTIAL, commit 8955e1b)
    delivered the ledger verification + auditor security-event views, but still open: malware
    scanning of evidence uploads (not available on this machine; not wired — evidence uploads
    themselves are implemented, see item 47); full 24-screen coverage audit +
    design-token/accessibility/responsive/keyboard/screen-reader pass; browser rendering tests and
    PDF/QR visual checks; SQL Server backup encryption/restore drill with synthetic data;
    log-redaction review. Stage 10 (final verification and handover: full suite + audits, fresh
    disposable-DB migration/seed/workflow/rollback test, docs, UAT matrix, known-limitations
    report) is NOT STARTED.
47. **[NEW] evidence upload convention.** evidence_reference format 'ev1:<uuid>.<ext>:<sha256>';
    files stored on local disk under storage/app/private/evidence (outside the webroot) with
    randomized <uuid>.<ext> filenames; allowlist mimes:pdf,jpg,jpeg,png, max 5120 KB (5 MB);
    plain text evidence_reference still accepted when no file is uploaded; download via
    GET /changes/{changeRequest}/evidence (changes.evidence.download) authorized for requester,
    PROGRAM_HEAD/COLLEGE_DEAN/VPAA/REGISTRAR, or the section instructor, with sha256
    re-verification before streaming (409 on mismatch) and a SECURITY/EVIDENCE_DOWNLOADED audit
    event. [OPEN] malware scanning is not available on this machine and is not wired.
48. **[NEW] fresh-database principal bootstrap.** On a brand-new database the migration login
    cannot connect until a database principal exists, and `02_configure_database.sql` cannot run
    until migrations created the tables. Setup order is therefore: create DB → bootstrap
    `bakas_migration` user + `db_owner` in that DB (sqlcmd as admin) → `php artisan migrate
    --env=migration --force` → `02_configure_database.sql` → `03_grant_application_execute.sql`.
    Verified in `DISPOSABLE_DB_DRILL.md` and documented in `SETUP_GUIDE.md`.
49. **[OPEN] Stage 10 UAT is automated only.** Coverage is the executable matrix in
    `UAT_MATRIX.md` (`EndToEndWorkflowTest` 1 test/86 assertions plus existing suites; 125 tests /
    941 assertions total) and the disposable-DB drill. The human UAT checklist (SEAIT reviewers,
    real authenticator app, phone QR scan, keyboard/screen-reader walkthrough) has NOT been
    executed or signed off.
50. **[OPEN] Stage 9/10 remaining limitations (supersedes the "NOT STARTED" status in item 46).**
    Stage 10 executed: fresh disposable-DB migrate/provision/rollback/re-migrate/UAT drill
    (DISPOSABLE_DB_DRILL.md), automated UAT matrix, SETUP_GUIDE, ROLE_GUIDE, README revision,
    traceability final revision, static accessibility scan (2026-12-25: 31 layout templates, 109
    labels, all visible controls labelled via matching id or aria-label; dynamic Blade IDs verified
    by inspection). Still open: manual WCAG 2.2 AA / screen-reader / keyboard audit; browser
    rendering tests; PDF/QR visual or scan verification; malware scanning (unavailable);
    off-host restore with exported certificate; load/scale testing; FR-18 deadlines/INC-DR tracker
    UI; human UAT sign-off.
51. **[NEW] WebAuthn ceremony JS + slip QR rasterization (2026-12-25 visual pass).** Browser
    ceremony implemented in `public/js/passkey-ceremony.js` (registration + action-bound step-up,
    secure-context guard, `role=status` messaging) and wired into profile security + the
    step-up partial on Registrar/Admin pages; verified in a real Chromium engine for script
    load, base64url round-trip and the guard message. **[OPEN]** No ceremony has completed
    against a real authenticator: `http://bakas.test` is not a secure context
    (`navigator.credentials` unavailable, verified in-browser) — ceremonies need HTTPS or
    localhost plus a WebAuthn authenticator. Slip QR: Dompdf silently dropped BaconQrCode
    inline SVG (found by rendered-PDF visual inspection); QR is now a GD-rasterized PNG
    (`SlipService::renderQrPng`), visually confirmed and machine-decoded back to the exact
    verify URL (zxing-cpp), with `SlipPdfQrTest` regression guard. Evidence:
    `VISUAL_VERIFICATION.md`.
52. **[NEW] FR-18 tracker implemented alert-only + second-pass findings (2026-12-25).**
    Deadline/INC tracker shipped (`DeadlineTrackerController`, routes
    `/registrar/deadlines`, `/instructor/deadlines`, `/student/deadlines`): official deadlines,
    late-submission flags from recorded timestamps, INC register (registrar/instructor) and
    own-status view (student). No INC completion deadline is recorded or inferred (no approved
    institutional rule; blueprint §10.5) and nothing auto-converts — `DeadlineTrackerTest`
    4 tests/31 assertions. Also this pass: axe-core 0 violations on 6 pages (incl. 3
    authenticated); headless-Chrome screenshots at 1280/500 verified visually (360 headless
    clipping diagnosed as Chrome min-window-width artifact, not a layout bug); localhost
    secure-context proof for WebAuthn (`supportError() == null`); ledger verifyChain timed at
    1k (~95ms) and 5k (~235ms warm) chained synthetic events (100k is a linear projection, not
    measured — verifier full-table loads); **[OPEN] concurrent-probe defect:** under 10-way
    concurrency on Laragon/Apache-Windows ~7-13% of requests intermittently 500 with
    `MissingAppKeyException` (45 logged 10:22-10:23, sequential traffic unaffected) —
    investigate before production (config:cache / non-Windows stack); malware scanning is
    available via Windows Defender MpCmdRun (EICAR-verified) as an operator procedure
    (`MALWARE_SCANNING.md`), in-app wiring still open. Evidence: `VISUAL_VERIFICATION.md`.
53. **[NEW] Evidence scan wired + config-cache mitigation proven (2026-12-25).** Malware
    scanning is now wired into evidence upload behind `BAKAS_EVIDENCE_SCAN_COMMAND`
    (fail-closed, audit `EVIDENCE_SCAN_REJECTED`); disabled by default so production MUST
    configure it (Defender template on Windows, ClamAV wrapper mapping exit 1->2 on Linux).
    Live finding: MpCmdRun false-cleans forward-slash paths ("was skipped", exit 0) — service
    normalizes separators on Windows and treats skip-output as unavailable; real-Defender
    proof clean/infected both correct through the service. The concurrent
    `MissingAppKeyException` defect is mitigated by `php artisan config:cache` (baseline
    5/60 HTTP 500 -> cached 60/60 and 200/200, zero new log errors; cache cleared after the
    experiment). SETUP_GUIDE §7 now requires config caching in deployed environments.
    Headless-Chrome browser smoke is repeatable via `scripts/browser-smoke.ps1` (exit 0
    locally). Still open: real-authenticator ceremony, manual screen-reader audit, CI
    browser suite, off-host restore, production-rate load test, human UAT.
54. **[NEW] Solo pass 2026-12-25 (items 36/40/45 resolved + cert-portability drill + CI gate).**
    - `GRADE_CHANGE_APPROVED` ledger event emitted on final Dean/VPAA APPROVE inside
      `usp_RecordGradeChangeDecision` (same transaction, ownership chain; optional params keep
      existing callers/no-event RECOMMEND valid). Workflow + E2E tests assert the 3-event happy
      chain (SUBMITTED → APPROVED → APPLIED). `totp_action_hash` binding still [OPEN] (item 40).
    - Slip issue form + `POST /registrar/slips` (`registrar.slips.store`) shipped.
    - Structured formula editor (rows, add/remove, weight total in integer hundredths, JSON
      preview, noscript fallback; JS verified in Chromium: 30/30/40 → 10000 hundredths,
      33.33/33.33/33.34 → 10000, blank rows skipped).
    - **Certificate-portability restore drill executed** (see `BACKUP_RESTORE_DRILL.md` addendum):
      fresh AES-256 encrypted backup → export cert + private key (password never recorded) →
      DROP CERTIFICATE → VERIFYONLY fails with "Cannot find server certificate …" (expected) →
      CREATE CERTIFICATE FROM FILE + PRIVATE KEY from the exported files → verify valid →
      restore to disposable DB (18 tables / 27 procedures, head 0) → dropped. Temp cert export
      files + .bak removed (needed SQL Server–owned file deletion via xp_cmdshell temporarily
      enabled, then disabled: `value_in_use = 0`; password stash deleted before file deletion).
    - **`scripts/ci.ps1`** local CI gate executed end-to-end, exit 0: Pint test-mode, full
      PHPUnit suite, composer audit, bakas_test migrate + provisioning 02 + gate 03, browser
      smoke (headless Chrome). Suite after pass: **143 tests / 1043 assertions**.
    - Still human-gated/open: real-authenticator WebAuthn ceremony, manual screen-reader
      audit, human UAT sign-off, SEAIT policy gates (rounding, INC rules, slip-disclosure
      privacy approval, PH mapping), independently configured CI runner, production-rate load
      test, `totp_action_hash` binding, cross-device session revocation.
55. **[OPEN] Human verification guide + dev accounts (2026-12-25).** All human-required steps are
    written down in `HUMAN_TESTING_GUIDE.md` (WebAuthn passkey ceremony on `http://127.0.0.1:8000`
    secure context, real-authenticator TOTP + recovery codes, workflow UAT, QR/compare,
    screen-reader/keyboard audit, SEAIT policy questions, optional infra). `scripts/make-dev-accounts.php`
    creates/resets synthetic dev accounts admin/registrar/instructor/student@bakas.test with a
    one-time console-printed temp password (`must_change_password=1`, MFA/passkeys cleared);
    accounts are live in the dev `bakas` DB. Human results pending; when received, record
    evidence here and in `VISUAL_VERIFICATION.md` / `UAT_MATRIX.md`.
56. **[FIXED 2026-12-25, critical] TOTP verification step math + enrollment UX.** Real human
    enrollment with Ente Auth exposed that `TotpService::verifyAndGetStep()` divided
    Google2FA::getTimestamp() (already the 30-second step counter) by 30 again, so the app
    verified 15-minute-slice codes no standard authenticator could match (tests had copied the
    same formula). Fixed to `(int) getTimestamp()`; `Unit/TotpCompatibilityTest` locks the
    behaviour against an independent RFC 6238 implementation. Enrollment screen now shows a
    server-rendered QR PNG (shared `App\Support\Qr\QrPng`, GD) + manual key + copy button;
    auth layout renders status/alert banners globally with added success/expiry flashes
    (password verified, enrollment confirmed, recovery acknowledged, session expired).
    `EnrollmentUxTest` 4/37; `scripts/ci.ps1` fixed so all 5 steps run (browser smoke
    previously unreachable); suite 154 passed / 1116 assertions. Evidence:
    `VISUAL_VERIFICATION.md` addendum 6.
57. **[FIXED/PROVEN 2026-12-25] Sprint A Batch A-1 (findings P2-01 containment, P0-01, P0-12,
    P0-13, P0-03, P1-02, P1-04).** Branch `sprint-a-1`, checkpoint `checkpoint/pre-sprint-a`
    at b6e9d05 (local only, no push).
    - **P2-01 containment:** `tests/TestCase.php` refuses any DB name other than `bakas_test`
      at application creation (before traits/`migrate:fresh`); `TestDatabaseGuardTest` 3/9.
    - **P0-01:** `scripts/make-dev-accounts.php` refuses unless `APP_ENV=local`, DB_HOST in
      localhost/127.0.0.1/::1, DB_DATABASE in allowlist `['bakas']`, no argv (rejects
      `--password`), before connecting; per-account unique generated temp passwords; audit rows
      `DEV_ACCOUNT_CREATED`/`DEV_ACCOUNT_RESET`; dev accounts rotated (old shared password
      invalid on all 4; 4 unique new passwords not printed; 4 audit rows); guard tests 4/16.
      Also fixed Pint-induced broken Kernel import in the script.
    - **P0-12:** `RouteInventoryTest` 4 tests lock the exact 26-route auth surface, assert no
      Fortify/Passkeys package routes or register/passwordless-passkey routes, and allowlist
      vendor/closure routes (`up`, `storage/{path}`, `_boost/browser-logs`).
    - **P0-13:** `usp_ProvisionUser` no longer accepts caller `@person_key` (server-generated
      `NEWID()` only); tests 3/12 (direct EXEC rejected, unique server keys, HTTP-supplied
      person_key ignored); existing helper fixture updated.
    - **P0-03:** `PasskeyStepUp` binds verification options + marker to action/target/nonce/
      user/expiry, consumes options atomically on first confirm attempt, rejects mismatches
      with `PASSKEY_STEPUP_REJECTED` audit rows; controller confirmOptions/confirm updated;
      marker requires matching user id; negative tests 5/45 (pending switch, expiry, wrong
      user, replay, context mismatch, single-use consume); 4 existing test fixtures now carry
      `user_id` marker field. Real ceremony still human-pending (P0-02).
    - **P1-02:** enrollment confirm throttled (`enrollment-confirm:{user}|{ip}`, 5/15min
      configurable), secret store + TOTP step consume + confirm wrapped in one `DB::transaction`
      with QueryException -> validation error (rollback verified via fault-injection, retry
      succeeds); `.env.example` `SESSION_ENCRYPT=true`, local `.env.testing` aligned; tests
      4/38 incl. `test_env_example_enables_session_encryption_by_default`; QR from b6e9d05.
    - **P1-04:** unknown-email login now always runs `Hash::check` against fixed cost-12 dummy
      bcrypt hash; added account-level (`account_max_login_attempts` 10) and IP global
      (`global_max_login_attempts` 100) throttles + `LOGIN_THROTTLED` audit; `AuditLogger`
      captures `ip_address`, `user_agent` (512 cap) and lets DB generate correlation id,
      passing them to `usp_AppendAuditLog`; audit events added for 2FA failures
      (`TWO_FACTOR_FAILED` reasons), `RECOVERY_CODE_USED`, `PASSWORD_RESET_REQUESTED/COMPLETED/
      FAILED`, `TOTP_ENROLLED`/`TOTP_DISABLED` (controller context), admin actions
      `ADMIN_USER_PROVISIONED`/`ADMIN_USER_UPDATED`/`ADMIN_MFA_RESET`; tests 8/69.
    - Verification: full suite **185 passed / 2800 assertions** (exit 0); composer audit clean;
      npm audit 0; `pint --test` passed; `bakas_test` restored (18 tables, 27 procedures, 26
      EXECUTE grants, `usp_AppendLedgerEvent` ungranted); runtime login boundary re-verified
      (SELECT allowed; UPDATE ledger_head / DELETE users denied Msg 229; EXEC
      usp_AppendLedgerEvent denied Msg 229). Evidence outside repo:
      `C:\laragon\tmp\bakas-sprint-a-evidence\`.
    - Caveats: dev DB `bakas` procedure `usp_ProvisionUser` still has old definition (no
      migrations/DDL run against `bakas` per batch rules; migration source + `bakas_test`
      carry the fix) — needs approved dev sync; P0-02 real ceremony still human-blocked;
      Batch A-2 not started.
58. **[FIXED/PROVEN 2026-12-25] Sprint A Batch A-2 (P0-07 scope/atomicity procedures,
    P0-08 atomicity, P0-10 session epoch, P0-11 bootstrap-only administrator) + approved
    dev sync.** Branch `sprint-a-1` (local only, no push, not merged to `main`); commits
    `f95fbc2` (P0-07), `81041ed` (P0-08), `5d941a1` (P0-10), `adbd850` (P0-11).
    - **P0-07:** `usp_CreateGradeChangeRequest` requires the actor to be the section's
      assigned instructor; `usp_RecordGradeChangeDecision` fails closed when
      `program_head_user_id`/`college_dean_user_id` is NULL or not the actor (no role-holder
      fallback, THROW 51325); request detail/evidence scoped to requester, section instructor,
      assigned PH/Dean, VPAA only for `POST_DEADLINE`, and Registrar; concern tickets enforce
      responders (Registrar, section instructor, or explicitly assigned staff) and legal
      transitions `OPEN -> IN_REVIEW -> RESOLVED|CLOSED` only in `usp_UpdateGradeConcernTicket`
      (THROW 51333/51335). `ScopeAndConcernPolicyTest` 7/60; existing concern fixtures moved to
      the legal two-step flow.
    - **P0-08:** all 24 mutation procedures (plus pre-existing submission guard) require a
      caller-owned transaction (`@@TRANCOUNT = 0` -> THROW 51340) before mutating; decision/
      apply/issue/revoke require non-NULL ledger parameters (THROW 51326/51341/51342/51343);
      `usp_RevokeGradeSlip` no longer silently skips the ledger append; `usp_SaveGradeDraft`
      writes `GRADE_DRAFT_SAVED` audit rows; every PHP mutation call site is wrapped in
      `DB::transaction`. `ProcedureAtomicityTest` 5/44 proves outside-transaction refusal with
      zero state change and forced rollback of grade+ledger+audit+slip together; direct-EXEC
      test fixtures updated to supply the required transaction.
    - **P0-10:** `users.session_epoch` column added (create-users migration inline plus guarded
      forward migration `2026_12_24_160000_add_session_epoch_to_users`; still 18 tables);
      `EnforceSessionPolicy` fails closed on missing `auth.started_at`/`auth.session_epoch` or
      epoch mismatch and rechecks `is_active`, `must_change_password`, and staff TOTP
      enrollment every request; `usp_UpdatePasswordHash`, `usp_ResetUserMfa`,
      `usp_DisableUserTwoFactor` bump the epoch and `usp_UpdateUserAccount` bumps it on
      deactivation, killing other live sessions (acting self-service session re-synced via
      `AuthSession::syncEpoch`); pending-auth state carries an account-state snapshot
      (epoch/active/must-change/role/email/student/department/TOTP-confirmed) revalidated in
      `AuthSession::user`/`advance`. `SessionPolicyEpochTest` 9/70; all `activeSession` test
      helpers now carry `auth.session_epoch` and staff fixtures carry confirmed TOTP.
    - **P0-11 (option a, bootstrap-only administrator):** `ADMINISTRATOR` removed from the UI
      creation allowlist and create form (existing administrators may retain the role on
      update, promotion is rejected in controller and in `usp_ProvisionUser`/
      `usp_UpdateUserAccount`, THROW 51216; first administrator remains the documented
      out-of-band SQL bootstrap in `SETUP_GUIDE.md` / guarded dev script). Temporary passwords
      are delivered once in the direct `no-store` response body — never session, never old
      input (creation audit rows `USER_PROVISIONED` + `ADMIN_USER_PROVISIONED` verified, not
      duplicated). Sensitive updates (email, student_number, role, active status) require fresh
      password + TOTP + reason: TOTP step consumed inside the update transaction so rejections
      roll back consumption and replays fail; audited as `ADMIN_USER_UPDATED` with
      `changed_fields`. `BootstrapAdminAndSensitiveUpdateTest` 4/60; existing admin tests
      updated to the new contracts.
    - **Dev sync (approved once, `bakas` only):** before 18 tables / 27 procedures / 26
      EXECUTE grants, `usp_AppendLedgerEvent` ungranted, no `session_epoch` column, old
      `usp_ProvisionUser`; applied pending migration + current procedure sources via
      migration login, then provisioning 02 + gate 03 (both exit 0). After: 18 / 27 / 26,
      `usp_AppendLedgerEvent` still ungranted, `session_epoch` present, bootstrap-only guard
      present, `@person_key` parameter gone, transaction guards in 25 procedures; the four
      rotated dev accounts still exist with `must_change_password = 1` (passwords never
      printed).
    - Verification: full suite **210 passed / 3039 assertions** (exit 0); `composer audit`
      exit 0 (no advisories); `npm audit` exit 0 (0 vulnerabilities); `pint --test` exit 0;
      `RouteInventoryTest` 4/1495; `bakas_test` restored (18/27/26, ledger appender
      ungranted); runtime-login boundary re-verified on `bakas_test` (SELECT allowed; UPDATE
      ledger_head / DELETE users / EXEC `usp_AppendLedgerEvent` denied Msg 229). Evidence
      outside repo: `C:\laragon\tmp\bakas-sprint-a-evidence\` (`dev-sync-before/after.*`,
      `boundary-runtime-login.txt`, `batch-a2-*-audit.txt`, restore counts).
    - Caveats: P0-02 real passkey ceremony remains human-blocked (not faked); branch not
      merged and not pushed.
59. **[FIXED/PROVEN 2026-12-25] Sprint B Batch B-1 (P0-04 draft visibility, P0-05 slip
    compare completeness, P0-06 slip-status ledger cross-check).** Branch `sprint-b`
    from pushed `main` 9bc57e0; checkpoint `checkpoint/pre-sprint-b` at 9bc57e0 (local
    only). Commits `13dfaf0` (P0-04), `3cfd616` (P0-05), `9c4c098` (P0-06); no merge, no push.
    - **P0-04:** student-visible grade queries filter `entry_state IN (SUBMITTED, FINAL)` in
      the query itself — `StudentPortalController::grades`/`history` (draft/voided history
      now 404) and `DeadlineTrackerController::student` (submitted/final entries join the
      left join; INC register filtered). Staff tracker views unchanged. Slip snapshots
      already filtered at issuance (regression-locked). No units/verbal/GWA presentation
      invented (waits on the [OPEN] GWA policy). `DraftGradeVisibilityTest` 5/28.
    - **P0-05:** `SlipService::compare` requires the complete printed set — exactly the
      snapshot subject codes, no duplicates, each value compared against the official
      `seait_grade` only; `percentage_normalized` is no longer an acceptable substitute
      (guessing oracle removed). Match/no-match only, rate limiting unchanged.
      `SlipCompareCompletenessTest` 4/20 (subset, percentage-only, superset/duplicate/
      altered all no-match; exact full set matches).
    - **P0-06:** `SlipService::verify` no longer trusts the `slip_status` column: snapshot
      student/term/version must agree with the row columns, and the column status must
      equal the ledger-derived status (mismatch or no slip event = invalid, fail closed,
      never auto-repair). `LedgerVerifier::derivedSlipStatuses()` replays SLIP_ISSUED/
      REVOKED/SUPERSEDED plus GRADE_CHANGE_APPLIED supersession (reissue and applied
      changes supersede prior VALID slips for the student+term);
      `reconcileSlipStatuses()` compares every slip row, `report()` includes
      `slip_reconciliation` in overall validity, and the ledger verification page shows
      the slip-status section. `SlipLedgerCrossCheckTest` 4/30 (revoked/superseded
      tampered back to VALID fails; valid passes; column student tamper fails).
    - Verification: full suite **223 passed / 3117 assertions** (210/3039 baseline +13/+78;
      exit 0); `composer audit` exit 0 (no advisories); `npm audit` exit 0 (0
      vulnerabilities); `pint --test` exit 0; `RouteInventoryTest` 4/1495; `bakas_test`
      restored (18/27/26, appender ungranted); runtime-login boundary re-verified
      (SELECT allowed; UPDATE/DELETE/EXEC denied Msg 229). Evidence outside repo:
      `C:\laragon\tmp\bakas-sprint-b-evidence\`.
    - Caveats: Batch B-2 (P0-09) not started, awaiting approval; P0-02 real ceremony
      remains human-blocked; dev `bakas` untouched in this batch; no merge, no push.
60. **[FIXED/PROVEN 2026-12-25] Sprint B Batch B-2 (P0-09 grade-change application
    integrity).** Branch `sprint-b` (local only, no merge, no push); commit `81524bd`.
    - **Full-content apply:** `grade_change_requests` gained
      `proposed_component_scores_json` (create migration inline + guarded forward
      migration `2026_12_24_160001...`; still 18 tables). The instructor request flow
      captures the proposed component snapshot (canonical JSON) at creation;
      `usp_ApplyApprovedGradeChange` now writes `component_scores_json` +
      `grade_content_hash` together with mark/percentages/grade in the caller's
      transaction (P0-08 guards retained), failing closed before any mutation when the
      proposed scores (THROW 51345, NUMERIC) or the caller-computed content hash
      (THROW 51346) are missing. The applied ledger payload carries
      `component_scores` + `formula_version_id`; the hash is `contentHash(payload)`
      exactly as submission computes it.
    - **Slip supersession events:** applying supersedes the student's VALID slip for
      the term and appends a `SLIP_SUPERSEDED` ledger event chained directly after
      GRADE_CHANGE_APPLIED in the same transaction (THROW 51344 when a VALID slip is
      affected but supersede parameters are missing). Superseded slips fail public
      verification through the P0-06 ledger cross-check (explicit event now present).
    - **Full-content reconciliation:** `LedgerVerifier::reconcileCurrentGrades()` now
      also compares component scores, formula version (when present in the payload),
      and the stored `grade_content_hash` against the latest ledger payload — tampered
      components or hash are caught even when headline values agree.
    - **Safe defaults flagged:** pre-fix approved requests without a proposed
      component snapshot cannot be applied (fail closed; a new request is required);
      no [OPEN] policy invented (rounding/INC/DR/GWA/honors untouched).
    - Tests: `GradeChangeApplyIntegrityTest` 4/63 (apply -> components+hash match,
      slip superseded + event + verify fails, verifier catches tampered components
      and hash, mid-apply rollback leaves grade/slips/ledger unchanged, fail-closed
      missing hash/supersede-params/scores). `ProcedureAtomicityTest` direct-apply
      fixtures updated for the new required parameters.
    - Verification: full suite **227 passed / 3180 assertions** (223/3117 baseline
      +4/+63; exit 0); `composer audit` exit 0 (no advisories); `npm audit` exit 0 (0
      vulnerabilities); `pint --test` exit 0; `RouteInventoryTest` 4/1495;
      `bakas_test` restored (18/27/26, appender ungranted); runtime-login boundary
      re-verified (SELECT allowed; UPDATE/DELETE/EXEC denied Msg 229). Evidence
      outside repo: `C:\laragon\tmp\bakas-sprint-b-evidence\` (`batch-b2-*`).
    - Caveats: P0-02 real ceremony remains human-blocked; dev `bakas` untouched in
      this batch (procedure/column changes apply via migrations on next sync/merge);
      no merge, no push — Sprint B merge/push is a separate approval.
61. **[FIXED/PROVEN 2026-12-25] Sprint C Batch C-1 (P1-12, P1-05, P1-06, P1-07, P1-08).**
    Branch `sprint-c` from pushed `main` c89a35c; checkpoint `checkpoint/pre-sprint-c`
    at c89a35c (local only). Commits `241933e` (P1-12), `699d6a8` (P1-05), `8baf57a`
    (P1-06), `1ca400a` (P1-07), `1aad8bf` (P1-08); no merge, no push, dev untouched.
    - **P1-12:** `usp_SaveGradeDraft` update branch returns the existing
      `grade_entry_id` (was `@enrollment_id`); audit target follows. Test 1/5 with
      diverged IDs.
    - **P1-05:** formulas referencing DRAFT entries are LOCKED against edits
      (chosen over recompute — safe default, no silent recomputation policy invented),
      and activating a new version while drafts exist is blocked; `FormulaEngine`
      canonical JSON now uses shared `CanonicalJson` (sorted keys + NFC) and
      `usp_SaveGradeFormula` recomputes the definition hash in SQL
      (`HASHBYTES` over the UTF-16LE basis the engine now uses) rejecting mismatches;
      `usp_SubmitGradeSheet` enforces section OPEN status, submission deadline, and
      roster completeness (every ENROLLED student) plus numeric-value completeness
      before mutating; attestation text is persisted in each GRADE_SUBMITTED ledger
      payload; correction requests compute from the entry's own `formula_version_id`
      (active formula is only a fallback). Tests 7/30.
    - **P1-06:** enforced rule (flagged): a correction request must carry an uploaded
      evidence file OR a non-empty recorded evidence reference; plain references are
      recorded justification only, and crafted server-format `ev1:` references without
      an upload are rejected. Files are stored BEFORE the DB transaction (storage
      failure => no orphan row) and deleted on DB failure (no orphan file).
      `usp_RecordGradeChangeDecision` computes `totp_action_hash` authoritatively in
      SQL over actor/request/entry/role/step/decision/old+proposed values/verification
      time — decision rows are never NULL. Tests 5/32.
    - **P1-07:** slip IDs allocated from new `dbo.seq_grade_slip_id` SEQUENCE (guarded
      migration `160002`, starts after existing max; not a table) with explicit
      identity insert in `usp_IssueGradeSlip` (missing ID fails closed, THROW 51351);
      MAX+1/TABLOCKX prediction removed. PDF renders INSIDE the issuance transaction
      before insert (render failure => nothing issued, retryable). Snapshot now
      requires `enrollment_status='ENROLLED'`. Student PDF downloads verify
      hash/signature/snapshot-identity/ledger status via `verifiedSnapshot()` before
      rendering (tampered => 403). Tests 4/16.
    - **P1-08:** `CanonicalJson` NFC-normalizes object KEYS (sorted) so key-order and
      Unicode variants hash identically; decimal strings preserved (`90.50` stays
      `90.50`); empty PHP array encodes `[]` (defined). `LedgerVerifier` checks
      envelope `schema_version` and `event_id` (format + column agreement), reads
      `ledger_head` with UPDLOCK/HOLDLOCK inside the verification transaction, and
      streams the ledger/entries/slip-events via chunked reads. Key strength enforced:
      `LedgerCrypto` construction and slip signing refuse keys under 32 characters.
      Tests 4/19.
    - Verification: full suite **248 passed / 3282 assertions** (227/3180 baseline
      +21/+102; exit 0); `composer audit` exit 0; `npm audit` exit 0;
      `pint --test` exit 0; `RouteInventoryTest` 4/1495; `bakas_test` restored
      (18/27/26, appender ungranted; sequence object does not affect counts);
      runtime boundary Msg 229 verified. Evidence: `C:\laragon\tmp\bakas-sprint-c-evidence\`.
    - Deferred/flagged: submission-time percentage recomputation and section locking
      on submit NOT implemented (prompt scope was checks + persistence; locking
      chosen for formula drafts instead); malware-scanner production enablement
      unchanged (existing fail-closed-when-configured behavior); slip PDF watermark
      and snapshot completeness statement not done (C-2/UI territory); 100k-event
      verifier timing not run at prototype scale and per-entry ledger lookups in
      reconciliation remain (set-based rewrite deferred); definition-hash basis
      changed UTF-8 -> UTF-16LE to match SQL recomputation (stored dev hashes are
      write-only going forward); P0-02 remains human-blocked.
62. **[FIXED/PROVEN 2026-12-25] Sprint C Batch C-2 (P1-03, P1-01, P1-09, P1-10, P1-11).**
    Branch `sprint-c`; commits `4c41c29` (P1-03), `16b6f2f` (P1-01), `885a5c7` (P1-09),
    `b3f0baf` (P1-10), `a2b42da` (P1-11), `82ac951` (PHPUnit memory limit). Local only;
    no merge, no push; dev `bakas` untouched by this batch.
    - **Pre-work hash-basis verification (read-only):** dev `bakas`
      `formula_versions_total = 0` (`utf8=0 utf16le=0 neither=0`) and `DatabaseSeeder`
      seeds no formulas; no stored UTF-8 definition hashes exist, so no data fix or
      migration was needed (evidence `hash-basis-verification.txt`).
    - **P1-03:** minimum password length 15; Argon2id default verified available on this
      PHP 8.4.29 build (`password_algos = 2y,argon2i,argon2id`, `PASSWORD_ARGON2ID`
      defined) so no bcrypt-only deviation; old bcrypt hashes still verify and rehash to
      Argon2id on successful login (`rehash_on_login`); CommonPassword denylist on
      set/reset; existing passwords not force-reset. `config/hashing.php` added; length
      hints updated in first-login/reset/profile views. Tests 5/39.
    - **P1-01:** real role-scoped dashboards replace the Screen 06 stub for all 8 roles:
      Instructor (own sections + enrolled/draft/submitted counts), Program Head / College
      Dean (pending queues mirroring exact assigned-or-department-fallback scope), VPAA
      (pending post-deadline), Registrar (approved-for-application count, slip status
      counts, ledger sequence), Administrator (active/inactive accounts, pending
      first-login, active staff without confirmed TOTP; no grade data), Auditor
      (read-only audit/ledger counts), Student (own SUBMITTED/FINAL grades and own slips
      only; DRAFT/VOIDED never queried or counted). Empty states for every role. Tests
      13/162 (pre-fix 13 failed against the stub).
    - **P1-09:** `StatusCatalog` + `<x-status-badge>` render human labels and consistent
      tones across admin/queue/registrar/changes/security plus student/instructor/
      tracker/dashboard views (raw enum codes no longer printed; option labels
      humanized, values unchanged). Destructive actions (MFA reset, slip revoke,
      recovery-code rotation, TOTP disable, passkey removal) get danger styling and
      `data-confirm` confirmation handled by app.js. Skip link + `#main-content` target
      + `aria-current="page"` on active nav links. Also fixes passkey destroy URL on
      profile security (`$passkey->id`; stdClass route param 500 when passkeys existed).
      Tests 5/120.
    - **P1-10:** queues no longer contain inline per-row decision forms - each row links
      to the request review screen (`changes.show`), where the decision panel renders
      only for the authorized role/stage and is hidden for maker-checker or
      already-decided same-person cases (server-side enforcement unchanged). Gradebook
      attestation moved off the editing grid to `GET /instructor/sections/{section}/submit`
      (roster summary, formula version, missing/draft counts, attestation + TOTP;
      assigned instructor only). Passkey step-up presented as one guided flow: evolving
      pending-action guidance, preserved submitted input, matching pending action/target,
      and automatic resumption of the matching protected form after verification
      (server-side one-use marker unchanged). Program Head queue/detail/dashboard mask
      student name and student number via `StudentReference` (blueprint Screen 17);
      College Dean/VPAA keep full references. Tests 5/93.
    - **P1-11:** real `resources/css/app.css` / `resources/js/app.js` through Vite
      (`@vite` in app/auth/public/verify layouts); all design tokens live once in
      `app.css` with styles scoped by `page-*` body classes; per-layout inline styles
      removed (PDF print stylesheet intentionally kept). Flagged choices: removed unused
      Tailwind tooling (`@tailwindcss/vite`, `tailwindcss`) and the bunny external font
      plugin rather than adopting them - `DESIGN.md`'s established identity is
      centralized hand-written CSS with the system font stack (offline-safe, no webfont
      downloads); Alpine/Lucide were never installed. Custom accessible pagination view
      `pagination.bakas` registered as Paginator default; every form control receives
      `aria-invalid` + `aria-describedby="form-errors"` when its field has a validation
      error, pointing at the id'd error summary. `npm run build` exit 0 (manifest/assets
      emitted; `public/build` stays gitignored so build before tests). `phpunit.xml`
      raises test-process memory_limit to 512M because the default 128M CLI limit was
      exhausted in Dompdf PDF rendering with the larger suite (commit `82ac951`). Tests
      4/56.
    - Verification: `php artisan test --compact` exit 0 - **280 tests, 280 passed, 3774
      assertions** (248/3282 C-1 baseline: +32 tests); `composer audit` exit 0 (no
      advisories); `npm audit` exit 0 (0 vulnerabilities); `npm run build` exit 0; `pint
      --test` exit 0; `RouteInventoryTest` 4/1511; `bakas_test` restored (`migrate
      --env=migration --force` exit 0 incl. sequence 160002; sqlcmd 02 exit 0; 03 exit
      0; 18 tables / 27 procedures / 26 EXECUTE grants / append-ledger grants 0 /
      session_epoch column 1); runtime boundary on `bakas_app_login`: SELECT allowed,
      UPDATE `ledger_head` Msg 229, DELETE `users` Msg 229, EXEC `usp_AppendLedgerEvent`
      Msg 229. Evidence: `C:\laragon\tmp\bakas-sprint-c-evidence\` (`batch-c2-*`,
      `p1-*`, `hash-basis-verification.txt`). Per-finding UI evidence is view tests
      (`RoleDashboardScopeTest`, `StatusPresentationTest`, `WorkflowUxTest`,
      `FrontendFoundationTest`); no screenshot/browser-rendering run in this batch.
    - Flagged/deferred: no screenshots or manual screen-reader/axe pass in C-2 (view
      tests only; NFR-07 still not measured); `public/build` is gitignored so
      `npm run build` must run before tests in any fresh environment; legacy queue
      fallback rows for unassigned PH/Dean remain visible in queues while review/detail
      access stays assigned-approver only (P0-07 fail-closed), so those rows can 403 on
      review; P0-02 remains human-blocked; no merge/push.

63. **[FIXED/PROVEN 2026-12-26] Sprint D (P2-01..P2-06 + carry-overs 0a/0b).** Branch
    `sprint-d` from `checkpoint/pre-sprint-d` at `2be7f32`; local only, no merge/push,
    dev `bakas` untouched. Commits: `64985f6` (0a unassigned-approver queue labels +
    no blocked review link; detail 403 unchanged), `16e81f5` (0b browser smoke DOM
    content assertions + optional authenticated agent-browser flow; 18 checks pass;
    21 screenshots and 23-page axe-core 0 violations/0 incomplete in evidence),
    `a162d5d` (P2-01 test quality: removed ExampleTests, shared activeSession(),
    CsrfProtectionTest/XssEscapingTest/ConcurrencyTest, coverage include config),
    `0623c37` (P2-02 GitHub Actions workflow + ci.ps1 sqlcmd discovery/fail,
    CiConfigurationTest), `9700363` (P2-03 CLAUDE pointer, MIT LICENSE, SECURITY.md,
    safe env defaults, env-var provisioning passwords, gate 03 stale-grant revocation,
    HygieneConfigurationTest), `5c722d2` (P2-05 guarded idempotent synthetic demo
    seeder + DEMO_RUNBOOK, DemoSeederTest), `a6d0b54` (P2-06 UserPolicy +
    AUTHORIZATION.md policy-equivalent matrix, LIKE wildcard escaping, SecurityHeaders
    + TRUSTED_PROXIES, constant-time RecoveryCodeMatcher, v1/v2 key rotation;
    HardeningTest/PoliciesTest/KeyRotationTest), then this P2-04 docs truth pass.
    End-of-batch gate: `npm run build` exit 0; full suite 304 passed / 4083 assertions
    exit 0 (baseline 280/3774; -2 ExampleTests, +26 new tests); composer audit exit 0;
    npm audit 0; pint --test exit 0; RouteInventoryTest 4 passed; `bakas_test` restored
    18/27/26 appender ungranted; runtime boundary Msg 229. Evidence:
    `C:\laragon\tmp\bakas-sprint-d-evidence\`.
    - Flagged/deferred: coverage percentage unavailable locally (no xdebug/pcov);
      GitHub Actions workflow not run on GitHub and Docker unavailable locally (SQL
      Server container step locally unverified); authenticated browser smoke not wired
      into CI; P0-02 real passkey ceremony still human-blocked; [OPEN] policy gates
      unresolved; manual screen-reader/WCAG audit and human UAT sign-off remain open;
      no merge/push.

64. **[IN PROGRESS 2026-12-26] UI/UX upgrade Batch U-1 Foundation (branch
    `design/ui-ux-upgrade` from `e6f9f29`; checkpoint `checkpoint/pre-ui-ux-upgrade`).**
    Presentation-only foundation, no backend/route/schema/auth changes: tokens v2
    (spacing/radius/elevation/typography/motion/semantic aliases), self-hosted Inter +
    Inter Tight variable fonts through Vite with OFL license files, Lucide inline SVG
    `<x-icon>` component + 77-icon catalog (ISC), restyled buttons/inputs/badges/alerts/
    cards/tables/pagination, icon usage in status badges/alerts/brand/landing/verify/
    pagination, DESIGN.md updated with computed contrast ratios. Evidence: before/after
    screenshots (login 1280/390, instructor dashboard, admin users) and 24-page axe-core
    4.12.1 audit (0 violations/0 incomplete) in
    `C:\laragon\tmp\bakas-ui-redesign-evidence\`; `VISUAL_VERIFICATION.md` addendum 7.
    Gate: `npm run build` exit 0; full suite 311 passed / 4467 assertions exit 0
    (baseline 304/4083; +7 UiFoundationTest); composer audit exit 0; npm audit 0; pint
    --test exit 0; RouteInventoryTest 4/1511; `bakas_test` restored 18/27/26 appender 0;
    runtime boundary Msg 229. Local only; no merge/push at batch gate.
    - Deferred: U-2 shell/dashboards (drawer/topbar/search/command palette/8 dashboards)
      and U-3 work screens (gradebook grid/autosave, queue/review, lists interactions,
      toasts, landing/verify polish) not started; manual screen-reader audit and P0-02
      remain open; [OPEN] policies untouched.

65. **[IN PROGRESS 2026-12-26] UI/UX upgrade Batch U-2 Shell + Dashboards (branch
    `design/ui-ux-upgrade` from U-1 `a87df12`).** Presentation/interaction only; no route,
    schema, procedure, auth/session, scope/masking or audit behavior changes; dev `bakas`
    untouched; local only. Collapsible sidebar with grouped role-filtered icon nav, user
    card and subordinate sign-out; sticky topbar with breadcrumbs/page title/global search
    and Ctrl+K command palette (`NavigationCatalog` role-filtered commands, keyboard
    navigation, focus trap, Escape/focus restore); mobile drawer with overlay/focus trap/
    Escape at 390px. Read-only global search uses `GET /dashboard?q=` (no new route) via
    `GlobalSearch` scoped per role (PH masked with StudentReference, no grade values,
    escaped LIKE wildcards, no audit writes). All 8 dashboards rebuilt with icon stat
    cards/context, one `data-primary-action` primary action, empty states and recent
    activity limited to visible data (`recent_slips`, `attention_accounts`,
    `recent_events`). Tests: `GlobalSearchScopeTest` 6 (tests-first), `ShellUiTest` 6;
    StatusPresentationTest nav regex updated for icon/span markup only. Evidence: 45
    axe-core audits all 0 violations/0 incomplete, before/after 8-role dashboards 1280/390,
    palette/drawer/collapsed/search screenshots and keyboard-only log in
    `C:\laragon\tmp\bakas-ui-redesign-evidence\`. Gate: build exit 0; full suite 323 passed
    / 4977 assertions exit 0 (baseline 311/4467; +12/+510); composer audit exit 0; npm
    audit 0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18/27/26
    appender 0; runtime boundary Msg 229. No merge/push.
    - Deferred: U-3 work screens (gradebook grid/autosave/live preview, queue/review,
      list interactions, auth/step-up modals, landing/verify polish, toasts/live regions,
      gradebook autosave tests); manual screen-reader audit; P0-02 human-blocked; [OPEN]
      policy gates untouched.

66. **[COMPLETE PENDING MERGE 2026-12-26] UI/UX upgrade Batch U-3 Work Screens (branch
    `design/ui-ux-upgrade` from U-2 `d59b58c`).** Presentation/interaction only; no route,
    schema, procedure, auth/scope/masking/audit behavior changes; dev `bakas` untouched;
    local only. Gradebook grid (sticky header/student, formula chip, completeness meter,
    existing-endpoint autosave Saving…/Saved HH:MM, live preview/subtotal, inline cell
    validation, keyboard navigation, beforeunload guard); queue/review Evidence panel and
    decision guidance; registrar/admin table tools + mobile cards; passkey sheet progress
    states; TOTP step indicator; advisory password strength meter; plain-language public
    status guide/meanings; toast region, loading double-submit guard, skeleton, accessible
    confirmation modal naming the record (browser confirm removed). Tests:
    `WorkScreensUxTest` 7 (tests-first); `GradebookController` view-data only. Evidence: 52
    axe-core audits all 0/0; before/after 14 work screens ×1280/390; interaction log
    (gradebook edit/autosave, table tools, confirm modal record, password meter) in
    `C:\laragon\tmp\bakas-ui-redesign-evidence\`. Gate: build exit 0; full suite 330 passed
    / 5143 assertions exit 0 (baseline 323/4977; +7/+166); composer audit exit 0; npm audit
    0; pint --test exit 0; RouteInventoryTest 4/1511; bakas_test restored 18/27/26 appender
    0; boundary Msg 229. No merge/push.
    - Deferred: P0-02 passkey ceremony human-blocked; manual screen-reader audit; load
      testing; [OPEN] policy gates untouched; final merge/push awaits approval.

67. **[IN PROGRESS 2026-12-26] E-Series Batch E-1 Formula & Submission Integrity (branch
    `e-series` from `checkpoint/pre-e-series` at `f886e92`).** Local only; dev `bakas`
    untouched; 18-table cap preserved (no tables/columns added; 2 CREATE OR ALTER
    migrations, total 25). Commits: `e356877` E-1.1 formula editor per-component UI
    (type/threshold/badge/read-only JSON preview/live 100% validation; canonical JSON/hash
    unchanged), `9cf1bb6` E-1.2 single active formula per section (atomic deactivation) +
    locked_at_utc on draft reference + locked formulas UI, `57d4cac` E-1.3 submission
    recomputation in usp_SubmitGradeSheet from component scores + formula definition
    (fail closed), section lock on draft saves/autosave/new enrollments, locked gradebook
    banner + 422 autosave error surfacing, correction flow preserved. Tests: 3 E-1 test
    files 6 tests/67 assertions (pre-fix evidence 1 pass/5 fail); stale verifier fixture
    seait corrected. Gate: build exit 0; full suite 336 passed / 5210 assertions exit 0
    (baseline 330/5143; +6/+67); composer audit exit 0; npm audit 0; pint --test exit 0;
    RouteInventoryTest 4/1511; bakas_test restored 18/27/26 appender 0 (migrations 25);
    boundary Msg 229. Evidence: 6 axe audits all 0/0, before/after screenshots 3 pages
    ×1280/390, interaction log in `C:\laragon\tmp\bakas-e-series-evidence\`. No merge/push.
    - Deferred: E-2/E-3 not started; P0-02 human-blocked; manual screen-reader/UAT;
      [OPEN] policy gates untouched; no dev bakas sync.

68. **[IN PROGRESS 2026-12-26] E-Series Batch E-2 Evidence, Slips, Notifications
    (branch `e-series` from `56fe15c`).** Local only; dev `bakas` untouched; 18-table cap
    preserved (2 nullable columns, 2 migrations total 27; procedures 28 / grants 27).
    Commits: `b516044` E-2.1 evidence quarantine (UNSCANNED default, 423 download guard,
    Registrar rescan/reasoned override audited, never claims scanned), `23b610f` E-2.2 slip
    PDF watermark (VALID/SUPERSEDED/REVOKED + SLIP #n) + completeness statement + encrypted
    token ciphertext column so re-downloads include verify URL/QR (raw token never stored),
    `c4eeba6` E-2.3 notification center (derived from audit/ledger/approvals, last-seen marker
    column + usp_MarkNotificationsRead, topbar bell/list/mark-read, queued email default off),
    `a8bc0d8` E-2.4 narrow-width evidence-reference wrap. Tests: 12 new (EvidenceQuarantineE2Test
    5, SlipPdfCompletenessE2Test 3, NotificationsE2Test 4; pre-fix evidence logs in
    `C:\laragon\tmp\bakas-e-series-evidence\`). Gate: build exit 0; full suite 348 passed /
    5601 assertions exit 0 (baseline 336/5210; +12/+391); composer audit exit 0; npm audit 0;
    pint --test exit 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0
    (migrations 27); boundary Msg 229. Evidence: before/after screenshots 7 pages x1280/390,
    slip PDF renders 3 states, 14 axe audits all 0/0, interaction log. No merge/push.
    - Deferred: E-3 not started; P0-02 human-blocked; manual screen-reader/UAT;
      [OPEN] policy gates untouched; production scanner configuration remains operator duty;
      no dev bakas sync.

69. **[IN PROGRESS 2026-12-26] E-Series Batch E-3 Scale, Coverage, Docs, Deployment
    Readiness (branch `e-series` from `3bb2261`).** Local only; dev `bakas` untouched;
    no schema change (18 tables / 28 procedures / 27 grants / 27 migrations). Commits:
    `f7669ef` E-3.1 batched ledger reconciliation + scope-indexed slip derivation +
    verifyChain timestamp fast path (100,003-event benchmark: verify 31.6s -> 18.0s,
    reconcile 21.886s -> 0.514s, chain valid), `fd94c5c` E-3.2 parallel submission
    concurrency proof, `84e00ac` E-3.3 CI pcov coverage (text + clover artifact, no
    threshold; percentage pending first merge CI run — exact diff in commit),
    `2433c5e` E-3.4 deployment checklist/runbook + tested backup/drop/restore drill on
    bakas_test (ledger report valid before/after) + sqlsrv pinned consistently at 5.14.0,
    then this docs-truth commit. Gate: build exit 0; full suite 351 passed / 5641 assertions exit 0 (baseline 348/5601; +3/+40); composer audit exit 0; npm audit 0; pint --test exit 0;
    RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations 27);
    boundary Msg 229. Evidence: `e3-benchmark-*.txt`, `e3-restore-drill.txt`, pre/post-fix
    test logs in `C:\laragon\tmp\bakas-e-series-evidence\`. Merge-readiness reported with
    dev bakas sync plan; no merge/push/sync.
    - Deferred: P0-02 human-blocked; manual screen-reader/UAT; [OPEN] policy gates
      untouched; coverage percentage from first CI run at merge/push.

70. **[IN PROGRESS 2026-12-27] Design Polish V-Series Batch V-1 Password Fields +
    Loading/Assurance (branch `design/polish-v` from checkpoint
    `checkpoint/pre-polish-v` at `e0c80c1`).** Local only; no merge/push/dev sync;
    presentation/interaction only - no route/schema/procedure/auth/scope/masking/audit
    changes; dev `bakas` schema untouched. Commit `214be7f`: shared `<x-password-field>`
    component replaces every password input (login, reset, first login, account
    security, admin user detail) with one in-field 44px eye/eye-off icon button
    (aria-label "Show password"/"Hide password", aria-pressed, keyboard reachable,
    type=button, no separate Show button, 52px right padding so text never runs under
    the icon); loading & assurance system - thin brand-green indeterminate top progress
    bar on navigation/form submit, spinner + present-tense button loading labels with
    aria-busy + disabled + double-submit guard, page-transition overlay card only after
    ~600ms with an action-specific reassuring line (download responses skip the
    overlay), skeleton placeholders for dashboard stat cards/tables/notification lists
    after ~250ms, search "Searching..." state + aria-live result count (never echoes the
    query), toast templates with success/error icons, gradebook autosave wording
    "Saving... / Saved HH:MM / Couldn't save - retry", passkey button busy labels
    ("Verifying passkey..."/"Adding passkey..."), reduced-motion handling. Tests:
    `DesignPolishV1Test` 10 tests / 230 assertions (pre-fix 0 passed / 9 failed /
    1 error); stale "Save failed" string expectation in `FormulaSubmissionE1Test`
    updated to "Couldn't save" (intended wording alignment). Gate: build exit 0; full
    suite 362 passed / 5931 assertions exit 0 (baseline 352/5701; +10/+230); composer
    audit exit 0; npm audit 0; pint --test exit 0; RouteInventoryTest 4/1575; bakas_test
    restored 18/28/27 appender 0 (migrations 28); boundary SELECT ok, UPDATE/DELETE/
    EXEC-appender Msg 229. Evidence: before (66-screen main capture) vs after changed
    screens + loading-state captures, 28 axe JSONs all 0 violations / 0 incomplete
    (14 pages x 1280/390) in `C:\laragon\tmp\bakas-polish-v\`.
    - Deferred: V-2 (tables/grids/dates/numbers/sticky actions/contextual passkey sheet)
      and V-3 (forms/spacing/consistency sweep + all-66 after diff) not started; admin
      create has no password input (nothing to convert); P0-02/UAT/[OPEN] remain open.

71. **[IN PROGRESS 2026-12-28] Design Polish V-Series Batch V-2 Tables, Grids, Dates,
    Numbers (+ pre-batch password checklist) (branch `design/polish-v` from `f8a5c62`).**
    Local only; no merge/push/dev sync; presentation/interaction only - no
    route/schema/procedure/auth/scope/masking/audit changes; stored timestamps/numbers
    untouched. Commit `d41be9c`: password checklist on every new-password field
    (required 15-char tip vs guidance tips, live check icons + "N of 5 password tips
    met" aria-live summary, never blocking); HumanDate/NumberFormat support +
    `x-human-date` (Asia/Manila display, exact title, relative hints, date-only terms,
    one timezone note per page) across dashboards, queues, slips, deadlines, concerns,
    notifications, admin, profile, auditor and gradebook views; per-column decimals
    (Raw 2, Normalized 1, grade 1, weights 2); table-wrap scroll regions with
    sticky-right Actions, column priorities (nowrap codes, truncate+tooltip titles,
    right-aligned tabular numbers, wrapping deadline hints), text+arrow sortable
    headers with aria-sort, compact table-tools; row menus + native dialog modals for
    slip Revoke, registrar Departments/Terms/Subjects/Sections/Roster edits, student
    Open concern and gradebook Request correction (uniform row heights); passkey
    step-up as a contextual dialog auto-opening only when pending, empty status
    artifact hidden; recovery codes nowrap with Copy/Download .txt/Print + print
    styles. Tests: `DesignPolishV2Test` 12 tests / 283 assertions written first
    (pre-fix 0 passed / 11 failed / 1 error); stale revoke-confirmation assertion in
    `StatusPresentationTest` updated to modal/passkey hooks. Gate: build exit 0; full
    suite 374 passed / 6221 assertions exit 0 (baseline 362/5931; +12/+290; first run
    372/374 - one view-compile rename flake in a parallel concurrency worker and the
    stale assertion above, both rerun green, then full suite rerun clean); composer
    audit exit 1 ONLY from a newly published league/commonmark advisory
    (PKSA-xfng-ksst-nh51, installed 2.11.2 < 2.12.0, reported 2026-12-28 - no
    dependencies changed in V-2; dependency bump needs separate approval); npm audit
    0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27
    appender 0 (migrations 28); boundary Msg 229. Evidence: before 65-screen main
    capture + 29-page table measurements in `C:\laragon\tmp\bakas-polish-v\v2-before\`;
    after changed screens, dialog/checklist/recovery states and re-measurements in
    `v2-after\`; 34 axe JSONs all 0 violations / 0 incomplete (17 pages x 1280/390).
    - Deferred: V-3 (forms/spacing/consistency sweep + all-66 after diff) not started;
      wide tables scroll horizontally beneath the sticky Actions column at 1280px
      (actions never clipped; counts columns reachable by scrolling the table region);
      P0-02/UAT/[OPEN] remain open; league/commonmark advisory awaits an approved
      dependency patch.

72. **[IN PROGRESS 2026-12-28] Design Polish V-Series Batch V-3 Forms, Spacing,
    Consistency Sweep (+ approved commonmark patch) (branch `design/polish-v` from
    `71caf32`).** Local only; no merge/push/dev sync; presentation/interaction only
    (no route/schema/procedure/auth/scope/masking/audit changes). Separate dependency
    commit `29eecab`: league/commonmark 2.11.2 -> 2.12.0 lockfile-only (composer.json
    unchanged; laravel/framework v13.49.0 requires ^2.8.1; exact diff is one package
    version/reference/branch-alias in composer.lock) resolving PKSA-xfng-ksst-nh51;
    composer audit exits 0. Design commit `d41be9c` is V-2; V-3 code commit `d6fb237`:
    .form-narrow caps single-column forms at 640px and .form-grid gives account
    security, issue-slip, create-user and admin-update forms a two-column label/field
    grid at >=900px (strength blocks/notes stay in the field column); formula editor
    prefills a subject+section name suggestion, shows Component type once (page
    guidance, not per card), adds a spaced Version history heading and a sticky
    total-weight bar; .page-head (title + subtitle + optional primary action) on key
    list pages and .empty-state cards replacing bare No... paragraphs; public
    slip-verify page gains the BAKAS brand header; slip PDF footer prints the human
    Philippine-Time issuance date (render-time only). Tests: `DesignPolishV3Test` 6
    tests / 97 assertions written first (pre-fix 0 passed / 6 failed). Gate: build
    exit 0; full suite 380 passed / 6318 assertions exit 0 (baseline 374/6221;
    +6/+97); composer audit exit 0 (clean after the approved bump); npm audit 0;
    pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender
    0 (migrations 28); boundary Msg 229. Evidence: all-66 after set in
    `v3-after\screenshots\` (repo `screenshots\` + `screenshots.zip` refreshed to it),
    hash-diff vs Kirby's set 60 changed / 6 identical / 0 missing / 0 extra
    (`v3-diff-vs-kirby.txt`); 28 axe JSONs all 0 violations / 0 incomplete (14 pages
    x 1280/390). Merge-readiness reported for design/polish-v (V-1+V-2+V-3 +
    commonmark) with no merge/push/sync performed.
    - Deferred: P0-02/UAT/[OPEN] remain open; no dev bakas sync (no schema change in
      the V-Series, so sync remains migrations/provisioning-only when approved).

73. **[IN PROGRESS 2026-12-28] V-Series Re-Audit Fixes F1-F5 (branch `fix/v-audit-fixes`
    from `main` at `13c169b`, checkpoint `checkpoint/pre-v-audit-fix`).** Local only;
    no merge/push/dev sync; presentation only. Code commit `343e675`: F1 submit-review
    roster Normalized %/SEAIT grade through NumberFormat; F2 notification email
    Occurred line humanized (Philippine Time, UTC+8); F3 .page-head completed on
    gradebook, submit review, ledger verify, notifications, both trackers, roster,
    grade history, admin user detail and account security (existing notes moved into
    subtitles; no invented header actions); F4 zero-row registrar Departments/Terms/
    Subjects/Sections/Roster render .empty-state cards with next-action copy (ledger
    confirmations and "No decisions recorded yet" left as-is per audit); F5
    NumberFormat::weight(null) returns an em dash. Accepted trade-offs stand (inline
    validation alerts instead of failure toasts, multi-panel primaries on account
    security, sticky-actions horizontal scrolling, passkey auto-open timing).
    Tests: `DesignPolishAuditFixTest` 4 tests / 69 assertions written first (pre-fix
    0 passed); WorkScreensUxTest roster fixture now enrolls a student so its
    table-tools assertion keeps covering the non-empty roster. Gate: build exit 0;
    full suite 384 passed / 6387 assertions exit 0 (baseline 380/6318; +4/+69);
    composer audit exit 0 (clean; no standing advisory rule carried over - any new
    advisory would have stopped the batch); npm audit 0; pint --test 0;
    RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations
    28); boundary Msg 229. Evidence: 10 changed-page screenshots + 20 axe JSONs all
    0/0 in `C:\laragon\tmp\bakas-polish-v\auditfix-after\`. Merge-readiness reported
    for fix/v-audit-fixes; no merge/push/sync performed.
    - Deferred: P0-02/UAT/[OPEN] remain open.

74. **[IN PROGRESS 2026-12-28] Docs Truth + CI Badge + Autocomplete Assertions
    (branch `fix/docs-truth-autocomplete` from `main` at `489cd79`, checkpoint
    `checkpoint/pre-docs-autocomplete`).** Local only; no merge/push/dev sync; docs +
    one test file + three autocomplete attributes, no behavior changes. Code commit
    `a9a3597`: forgot/reset email fields now `autocomplete="email"`, admin-show email
    gains `autocomplete="email"`; sign-in/current-password, new-password, login/create
    identifier (username) and one-time-code fields were already correct and are now
    asserted per field by `DocsTruthAutocompleteTest` (4 tests / 51 assertions, pre-fix
    1 passed / 3 failed pinpointing the three email fields above). Docs commit (this):
    README gains the CI badge and current counts (388 tests / 6438 assertions — the
    post-batch total, superseding the prompt's pre-batch 384/6387 baseline — plus
    latest CI coverage 93.31% lines and the merged-state wording), SETUP_GUIDE and
    HUMAN_TESTING_GUIDE counts updated, TRACEABILITY NFR-08 updated, DEPLOYMENT_CHECKLIST
    header counts/migrations (28) and dev-sync migration list (adds 180300) corrected;
    dated batch records (IMPLEMENTATION_STATUS/DECISION_REGISTER/TRACEABILITY addenda,
    FINAL_HANDOVER Stage-10 snapshot, UAT_MATRIX Sprint-D pass line) intentionally
    unchanged. Gate: build exit 0; full suite 388 passed / 6438 assertions exit 0
    (baseline 384/6387; +4/+51; first run 387/388 on the known parallel Blade
    view-compile rename flake in ConcurrencyTest, rerun green with warm view cache,
    full suite then rerun clean); composer audit exit 0 (clean; no standing advisory
    rule carried over and none was needed); npm audit 0; pint --test 0;
    RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0 (migrations
    28); boundary Msg 229. No screenshots/axe this batch (docs + invisible attributes
    only; no visual change). Merge-readiness reported; no merge/push/sync performed.
    - Deferred: P0-02/UAT/[OPEN] remain open.

75. **[2026-12-29] Production Strengthening S-1 — Runtime Correctness & Hardening
    (branch `fix/production-strengthening` from `main` at `3dcd523`, checkpoint
    `checkpoint/pre-production-strengthening`).** Local only; no merge/push/dev sync;
    external-assessment code-level findings only (institutional items stay out of
    scope). Code commit `e561ff8`: (1) `/health` is now a readiness probe — database
    unavailable returns HTTP 503 with `status: unavailable` (was always 200/`ok`);
    healthy stays 200; framework liveness remains separate at `/up`. (2)
    `SESSION_SECURE_COOKIE=true` explicit in `.env.example` + deployment table; test
    asserts Secure/HttpOnly/SameSite=lax on the session cookie under production
    config. (3) `SecurityHeaders` sends `Strict-Transport-Security:
    max-age=31536000; includeSubDomains` only when the request is HTTPS (direct or
    trusted-proxy scheme) — never over plain-HTTP local dev; TLS-edge requirement
    documented in DEPLOYMENT_CHECKLIST. (4) CSP: `script-src 'self' 'nonce-…'`
    (per-request nonce shared to views as `$cspNonce`) replacing `'unsafe-inline'`;
    the only two inline scripts (first-factor enrollment, gradebook JSON config)
    carry the nonce and a test asserts every src-less script in every view does.
    Remainder, deliberately: `style-src 'self' 'unsafe-inline'` stays because inline
    style attributes with dynamic values are used throughout the views and cannot be
    hashed without a larger refactor; `default-src 'self'`, `frame-ancestors 'none'`,
    `base-uri 'self'`, `form-action 'self'` retained, no external origins. (5)
    HUMAN_TESTING_GUIDE stale "not yet executed on GitHub" CI statement corrected.
    TeraAI's "password change does not end other sessions" finding is incorrect —
    `users.session_epoch` + `EnforceSessionPolicy` (P0-10) already revoke other
    sessions and `SessionPolicyEpochTest` already proves it (reset + profile
    flows); not rebuilt or duplicated. Tests first: `ProductionHardeningS1Test`
    5 tests / 36 assertions (pre-fix 0 passed / 5 failed). Docs commit (this):
    current counts 393/6474 in README/SETUP_GUIDE/HUMAN_TESTING_GUIDE/
    DEPLOYMENT_CHECKLIST/TRACEABILITY NFR-08 (+ DocsTruth assertions) and dated
    S-1 records here, IMPLEMENTATION_STATUS and TRACEABILITY Addendum 19; dated
    prior-batch records unchanged. Gate: build exit 0; full suite 393 passed /
    6474 assertions exit 0 (baseline 388/6438; +5/+36; first full-suite launch was
    killed by a 600s shell timeout, relaunched detached and ran clean); composer
    audit exit 0 (clean; no standing advisory rule — a new advisory would stop the
    batch); npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test
    restored 18/28/27 appender 0 (migrations 28, users 0, grade_ledger 0);
    boundary Msg 229 (UPDATE/DELETE/EXEC denied as runtime login, SELECT ok). No
    screenshots/axe this batch (CSP nonce attributes only; no visual change).
    Merge-readiness for S-1 reported; S-2 follows on the same branch; no
    merge/push/sync performed.
    - Deferred: P0-02/UAT/[OPEN] remain open; institutional blockers (SEAIT gates,
    DPO/PIA, pen test, production hosting/ownership, UAT sign-off) explicitly out
    of scope; style-src 'unsafe-inline' remainder as above.

76. **[2026-12-29] Production Strengthening S-2 — CI, Static Analysis, Secret Scan
    & Coverage Gate (branch `fix/production-strengthening`, continuing after S-1
    `5b3002c`).** Code/CI commit `627ea1e`, then this docs commit; no dev `bakas`
    sync (no schema changes).
    - **CI workflow (`.github/workflows/ci.yml`):** switched ODBC bootstrap to
      `packages-microsoft-prod.deb` (removed manual gpg keyring + duplicate
      `mssql-release.list`); pinned `sqlsrv-5.13.3` / `pdo_sqlsrv-5.13.3` (matching
      PECL Linux; local Windows remains `5.14.0+21120`) with explicit
      `phpversion("sqlsrv")` and `phpversion("pdo_sqlsrv")` assertion; enabled
      `fetch-depth: 0` + pinned `gitleaks` v8.30.1 (SHA-256 verified via
      `gitleaks_8.30.1_checksums.txt`, asset names verified against release JSON);
      added PHPStan level 5 step and `scripts/coverage-gate.php coverage.xml` step.
    - **Secret scan (`.gitleaks.toml`) — historical-hit report:** initial scan of
      119 commits flagged 7 `generic-api-key` hits, all verified synthetic and
      non-credential: 4 in `.github/workflows/ci.yml` lines 22, 27–29 (`0623c37`,
      disposable CI container `BakasCiSynthetic*Passw0rd2026` passwords), 2 in
      `tests/Feature/Security/PasswordPolicyTest.php` lines 76–77 (`4c41c29`,
      denylist example fixture), and 1 in `tests/Unit/TotpCompatibilityTest.php`
      line 47 (`b6e9d05`, RFC 6238 test vector). `.gitleaks.toml` uses
      `[extend] useDefault = true` with `[[allowlists]]` scoped strictly to those
      regex/paths. Negative control with a realistic planted `ghp_` token exited 1.
      Final auto-loaded config scan: 119 commits, 0 leaks (exit 0).
    - **PHPStan/Larastan (`phpstan/phpstan: 2.4`, `larastan/larastan: 3.16`,
      level 5 over `app`):** triaged 95 raw findings down to 0 errors:
      - Real bug fixed: `AdminUserController` lacked `use Throwable;`, so corrupt
        TOTP ciphertext escaped as HTTP 500 instead of a validation error. Added
        regression test
        `test_corrupt_totp_secret_yields_validation_error_not_server_error`
        (pre-fix `DecryptException` 500 proven).
      - Added `@property` docblock matching `users` schema on `App\Models\User`.
      - Simplified redundant `$evidenceFileName !== null` in
        `GradeChangeRequestController`, dropped redundant `InvalidPasskeyException`
        catch before `Throwable` in `PasskeyController`, removed unreachable
        `$normalized === [] ? new stdClass` branch in `CanonicalJson`
        (`array_is_list([])` returns earlier), and switched `HumanDate::relative()`
        from `true` to `CarbonInterface::DIFF_ABSOLUTE`.
      - `phpstan-baseline.neon` holds **1** documented upstream mismatch:
        `Laravel\Passkeys\Contracts\PasskeyUser::passkeys()` declares non-covariant
        `HasMany<Passkey, Model>` while Eloquent's `hasMany()` returns
        `HasMany<Passkey, $this>`.
    - **Coverage gate (`scripts/coverage-gate.php` + `CoverageGateTest`):**
      16 critical modules floored at or below CI run 52479893912 actuals. Caught
      and fixed Clover XML parsing (`$xml->xpath('/coverage/project//file/class')`
      instead of `$xml->project->file`, because PHPUnit's Clover writer nests
      namespaced `<file>` elements inside `<package>`). All 16 classes verified to
      exist via `class_exists()`. Fixed `CoverageGateTest::runGate()` to use
      cross-platform `proc_open()` instead of Windows-only `shell_exec`
      `EXITCODE:%ERRORLEVEL%`, and fixed `CiConfigurationTest` to match
      double-quoted `phpversion("sqlsrv")` / `phpversion("pdo_sqlsrv")`.
    - **Docs:** updated current-state counts to 397/6514, CI `5.13.3` vs local
      `5.14.0+21120` driver note, PHPStan/gitleaks/coverage-gate descriptions in
      README/SETUP_GUIDE/HUMAN_TESTING_GUIDE/DEPLOYMENT_CHECKLIST/TRACEABILITY
      NFR-08 + Addendum 20 + IMPLEMENTATION_STATUS (+ `DocsTruthAutocompleteTest`).
    - **Gate:** `npm run build` exit 0; `pint --test` exit 0; `phpstan analyse`
      exit 0 (0 errors, 1 baseline); `gitleaks` exit 0 (119 commits, 0 leaks);
      `composer audit` exit 0; `npm audit` exit 0; full PHPUnit suite **397 passed
      / 6514 assertions** exit 0 (baseline 393/6474; +4/+40); `RouteInventoryTest`
      4/1575; `bakas_test` restored 18/28/27 appender 0 (migrations 28, users 0,
      grade_ledger 0); boundary Msg 229 (`SELECT users` exit 0; `UPDATE
      ledger_head`, `DELETE users`, `EXEC dbo.usp_AppendLedgerEvent` denied Msg
      229 exit 1 as runtime login).
    - **Deferred:** GitHub Actions run of the updated workflow awaits push/PR
      approval; P0-02/UAT/[OPEN] and institutional blockers remain open/out of
      scope.

77. **[RESOLVED 2026-12-31 — Interactive UAT executed in dev `bakas` (synthetic) + wrap-up fixes]**
    Run dates 2026-12-30/31 against dev database `bakas` with synthetic accounts only
    (`scripts/make-dev-accounts.php` reset admin/registrar/instructor/student; Admin then
    provisioned `programhead@bakas.test` user 7 and `dean@bakas.test` user 8 with distinct
    `person_key`s A3455262… / FC2D1579…). `APP_URL` was temporarily pointed at
    `http://localhost:8000` (WebAuthn RP ID = `localhost`; `127.0.0.1` is rejected by the
    browser with `"This is an invalid domain."`).

    **Executed flow + evidence (`dbo.audit_logs` ids):**
    - **Task 1 (P0-02 real ceremony):** Registrar user 4 TOTP + passkey #1 "Windows Hello
      Laptop" (PASSKEY_REGISTERED success, audit #24, 2026-12-30 06:22:32 UTC); Admin user 3
      TOTP + passkey #2 "Admin Laptop" (audit #30), then action-bound step-up MFA reset on
      instructor user 5 (`ADMIN_MFA_RESET`/`MFA_RESET` success audit #31/#32 06:40:16 UTC;
      passkey `last_used_at` 06:40:14 UTC; zero `PASSKEY_STEPUP_REJECTED` rows). Tester
      confirmed real **Windows Hello** prompts completed in the browser; audit `user_agent`
      columns are NULL so the browser product was not captured; method = Windows Hello
      passkey. Registrar passkey #1 was used again for apply-approved-change (2026-12-31
      04:40 UTC) and revoke-slip (22:18:06 UTC) step-ups (`last_used_at` updated).
    - **Task 2:** TOTP enrollment + password+TOTP sign-in + recovery-code login + recovery
      reuse rejection + TOTP replay rejection confirmed by the tester.
    - **Task 3:** structure (CCS / 2026-2027-1 / IT101 / IT101-A OPEN, enrollment 1; audit
      #56–#60) → formula v1 (Quizzes 30 / Outputs 30 / Exams 40) → draft 89/89/89 (raw
      89.00000000, normalized 89.0, grade 1.9; entry 1) → attested TOTP submission
      (SHEET_SUBMITTED #67; ledger seq 1 `GRADE_SUBMITTED` hash AE92B77E… matching head) →
      student 6 first login + concern ticket 1 GRADE_QUERY (TICKET_CREATED #71) →
      instructor IN_REVIEW then RESOLVED (TICKET_UPDATED #78/#79; grade unchanged 89.0/1.9)
      → correction request 1 PRE_DEADLINE COMPUTATION_ERROR, proposed 95/95/95 → 95.0/1.4
      with text evidence reference (REQUEST_CREATED #80) → PH RECOMMEND with TOTP (approval
      step 1; DECISION_RECORDED #91) → Dean APPROVE with TOTP (approval step 2;
      DECISION_RECORDED #101; ledger seq 2 `GRADE_CHANGE_APPROVED` hash 5D76048F…) →
      Registrar passkey step-up apply (APPROVED_CHANGE_APPLIED #104; entry 95/95/95 →
      95.0/1.4; ledger seq 3 `GRADE_CHANGE_APPLIED` hash 5DB06504…) → slip 1 v1 VALID issued
      (SLIP_ISSUED #106; ledger seq 4 `SLIP_ISSUED` hash A6FE2E9A…; token ciphertext
      stored) → Task 4 desktop verify: Valid; compare `IT101 1.4` Match; `IT101 1.9` No
      match; bad token Invalid; optional revoke slip via passkey step-up → REVOKED
      (SLIP_REVOKED #109; ledger seq 5 `SLIP_REVOKED` hash 2D0C8E23… matching head). All 5
      ledger hashes matched `ledger_head`.
    - **P0-02 closure status:** the evidence above was reviewed and accepted as a real
      Windows Hello ceremony in dev (Registrar passkey #1 apply+revoke, Admin #2 MFA-reset,
      zero rejections); formal closure still awaits SEAIT sign-off on deployed HTTPS. This
      run is dev synthetic evidence and does not close institutional sign-off or `[OPEN]`
      policy gates.

    **UAT findings fixed in this wrap-up batch (branch `fix/uat-wrapup`, from `main @ 64e4b9e`,
    checkpoint tag `checkpoint/pre-uat-wrapup`):**
    1. Departments form marked nullable `parent_department_id` as HTML `required`, blocking
       the first department (server validation already nullable + `exists`). Fixed view
       (label "Parent department (optional)", no `required`) + tests.
    2. Submit-review copy claimed "no draft entries left" while draft entries are what
       submission locks. Replaced with accurate notes (missing entries block; drafts are
       locked/submitted) + tests.
    3. Concern form offered all four statuses from OPEN and the controller hid the
       procedure's transition error behind a generic message. Now only legal next statuses
       are offered (OPEN → IN_REVIEW; IN_REVIEW → RESOLVED|CLOSED; terminal read-only);
       controller pre-validates with explanatory messages and maps procedure THROWs; terminal
       shows a final-state note + tests.
    4. Registrar pending notification linked to the read-only `/changes/{id}` page and the
       sidebar queue had no pending indicator. Added scoped nav pending-action badges (only
       when count > 0: Registrar Approved corrections, PH Recommendations, Dean Change
       approvals, VPAA Post-deadline decisions; same scope as the queues, accessible
       "N pending" label), Registrar pending notification links to Approved corrections, and
       `/changes/{id}` shows a Registrar "Ready to apply" callout + tests.
    5. Grade-slip issuance failed under the least-privilege login: `SELECT NEXT VALUE FOR
       dbo.seq_grade_slip_id` needs UPDATE on the sequence, which provisioning 03 never
       granted (`Msg 229`; hidden by a generic error; tests ran as owner). Added idempotent
       `GRANT UPDATE ON OBJECT::[dbo].seq_grade_slip_id TO [bakas_application_role]` with a
       missing-sequence guard (THROW 51091) to `03_grant_application_execute.sql` + runtime
       `PermissionBoundaryTest` sequence test, re-ran 03 on dev `bakas` and restored
       `bakas_test`; removed `target="_blank"` from the issue-slip form (same-tab download;
       failures stay in place, no duplicate tab) and added a client-side searchable student
       filter ("Find student", no extra data exposed) + tests.
    6. Notification bell was an `<a href="/notifications">` that navigated away. Rebuilt as a
       button + anchored popover (`aria-haspopup="dialog"`, `aria-expanded`,
       `aria-controls`) with `UserNotifications::previewFor($user, 5)`, header + "See all
       notifications", 5 latest derived items, empty state, "Mark all as read" when unread >
       0, Esc/click-outside close with focus return, responsive desktop/390 layout;
       notification text keeps the no-student-identity/no-grade rule + tests.
    7. Docs/guide truth: HUMAN_TESTING_GUIDE corrected (localhost + `APP_URL` RP ID, admin
       passkey enrollment before admin step-up, concern two-step lifecycle, evidence
       quarantine note, compare-box purpose, password-reset note); UAT results/findings
       recorded; README coverage 93.31% → 93.38% lines (4429/4743).

    **Policy question recorded (no code change, `[OPEN]`, ties to gate 8):** password reset
    (`/password/email`) currently works for newly provisioned `must_change_password = 1`
    accounts and completing it clears the flag; Admin has no "reissue temporary password"
    action. Email-ownership-as-identity-proof is acceptable only with verified institutional
    mailboxes; local `MAIL_MAILER=log` (reset links in `storage/logs/laravel.log`) is
    dev-only. SEAIT decision required.

78. **[OPEN] Password reset for first-login accounts / Admin reissue flow.** See #77 policy
    note: decide whether accounts with `must_change_password = 1` may use the email reset
    flow (current default) or must be reissued a temporary password by an Administrator
    (requires an Admin reissue action that does not exist yet). Until decided, keep the
    current default and provision only verified institutional email addresses in real use.

    **Follow-up 2026-12-31 (review-approved):** new medium `composer audit` advisory
    `spomky-labs/cbor-php` PKSA-mrw2-86qh-r9n4 (installed 3.5.0; published 16:28 UTC) was
    patched lockfile-only to 3.5.2 (`0a547a0`; `composer.json` unchanged, `^3.4` constraint);
    no ignore rule added; `composer audit` now clean.

79. **[RESOLVED 2027-01-01 — CI Slip PDF failure root-caused + fixed] (branch `fix/ci-slip-pdf-extraction`)
    CI run 53079664629 attempt 1 on `main @ b6b3276` failed
    `SlipPdfCompletenessE2Test` at "student status watermark" (expected `SUPERSEDED` in
    extracted text). Evidence (`C:\laragon\tmp\bakas-ci-slip\`): probe PDFs rendered via
    `SlipService::renderPdf` contain the watermark in the content stream for all states;
    at 44pt `SUPERSEDED - SLIP #1` wraps across TJ operations (`SUPERSEDED - SLIP` / `#1`)
    while `VALID`/`REVOKED` fit one line, and the old helper (whole-PDF regex + NUL-strip)
    searches raw operator bytes, so platform font-metric chunk splits break it. CI rerun
    attempt 2 on the same commit passed fully (`OK (405 tests, 6629 assertions)`, lines
    93.06% (4480/4814), coverage gate green), proving non-deterministic extraction
    brittleness rather than missing Linux rendering. Fix: proper TJ/Tj extraction
    (linear `/Length` stream scan, decompression, literal/hex decoding, UTF-16BE +
    Windows-1252) in both PDF test helpers, watermark-specific compact assertions
    (`<STATUS>SLIP#<id>`), and watermark font-size 44pt → 36pt. Focused test 10/10 PASS;
    full suite 405/6636; gate green (see IMPLEMENTATION_STATUS). P0-02 status unchanged:
    dev Windows Hello evidence accepted, formal closure still awaits SEAIT sign-off on
    deployed HTTPS.

80. **[COMPLETE — human re-check confirmed 2027-01-01] Task 5 screen-reader audit.** Automated
    pre-pass executed 2027-01-01 (branch `fix/task5-scroll-regions`): 38 axe audits (19 screens ×
    1280/390) with 1 `landmark-unique` violation found and fixed (`initScrollableRegions`
    unique labels; re-audit 0 violations), focus sweep on 4 key pages with 0 unnamed
    tabbables, full suite 405/6639. Human listening/keyboard pass reported 2027-01-01: Tab order
    and zoom/360px passed; **2 findings fixed** on `fix/task5-scroll-regions`:
    1. Registrar → Grade slips: replaced the separate "Find student" search input + Student
       `<select>` with one accessible searchable Student combobox (`data-searchable-select`,
       ARIA `role="combobox"` / `role="listbox"`, arrow/Enter/Esc keyboard handling,
       hidden native `<select name="student_user_id">` preserved for server submission and
       progressive enhancement, `overflow: visible` on panels containing `.combobox`,
       capture-phase submit guard for unmatched typed text).
    2. `Esc` focus restoration: row menus (`details[data-row-menu]`) and `<dialog data-app-modal>`
       dialogs (including those opened from inside a row menu) now restore focus to the visible
       trigger (`<summary>` for row menus or the opener button) on close/`Escape` instead of
       dropping focus to `<body>`; notification bell and command palette already restored focus
       and were re-verified. `Escape` in an open combobox closes the listbox and keeps focus on
       the combobox input.
    Note: `Esc` closes overlays/menus/dialogs and returns focus to their trigger; it does not
    navigate browser history (`Alt + Left`). The tester confirmed the quick re-check of both
    fixes on dev `localhost:8000` on 2027-01-01 ("Yes, its done now") — Task 5 is closed.
    Deployment remains on hold per user instruction.

81. **[GATE PASSED — awaiting merge approval] Task 5 branch full pre-merge gate
    (`fix/task5-scroll-regions @ 18e1adf`, 2027-01-01).** composer audit exit 0; npm audit 0;
    Pint `--test` exit 0; PHPStan 0 errors; gitleaks 8.30.1 exit 0 (134 commits, 0 leaks);
    `npm run build` exit 0; full suite **405 passed / 6643 assertions** exit 0 (baseline
    405/6639; +4 assertions from `UatWrapupBatchTest` combobox/focus assertions in `475ea80`);
    `RouteInventoryTest` 4/1575; `bakas_test` restored 18 tables / 28 procedures / 27 EXECUTE
    grants / 1 sequence UPDATE grant / 0 appender grants / 28 migrations / 0 users /
    0 grade_ledger; boundary runtime login (`bakas_app_login`, `-I -b`): `SELECT users` exit 0,
    `UPDATE ledger_head` / `DELETE users` / `EXEC usp_AppendLedgerEvent` denied Msg 229.
    Docs-truth count reconciled 405/6639 → 405/6643 (README, SETUP_GUIDE, HUMAN_TESTING_GUIDE,
    DEPLOYMENT_CHECKLIST, `DocsTruthAutocompleteTest`; historical mentions kept).
    **Merge-readiness: READY** — no merge/push until user approval; handbook alignment (Task 6)
    branches from the new `main` after merge. Deployment remains on hold.

82. **[HANDBOOK-ALIGNED 2027-01-01 — branch `fix/handbook-alignment`, from `main @ 678a12f`]
    Task 6 alignment to the SEAIT Student Handbook 2026.** Official handbook copy added at
    `docs/reference/SEAIT-Student-Handbook-2026.pdf` (+ `docs/reference/README.md`, SHA-256
    `8814CA5C…B8E56C334`); `SEAIT_DECISION_BRIEF.md` revised; gates 1–10 above updated.
    Status: **5 answered by the handbook** (#4 §7.1.3 + §7.3; #5 §7.3.5; #6 §7.3.5(1)–(2);
    #7 §7.3.5 title/role, delegation open; #10 §7.3.5), **2 partial** (#2 Table 7-2
    authoritative, `ROUND_HALF_UP` 1dp stays an assumption; #3 DR §7.3.1 / GWA §7.3.2 / semestral
    honors §7.3.4 / Latin honors §10.4 recorded, INC still open), **4 reversible assumptions**
    explicitly not SEAIT decisions (#1 passkey step-up for high-impact + TOTP routine,
    policy-toggleable; #8 Admin-verified accounts + maker-checker by role+`person_key`;
    #9 public verify status-only, no names/grades, 256-bit unguessable token, labeled pending
    Privacy Officer approval and disabled for real records until approved; #11 Admin reissue
    temporary password + must-change + audit posture, current `/password/email` behavior
    unchanged — open as `#78`).
    **Code alignment:** (a) §7.3.5 two-week cap implemented — `late_change_cutoff_utc` may not
    exceed `grade_submission_deadline_utc` + 14 days, in `SectionController` validation (with
    form copy) and in `usp_SaveClassSection` THROW 51302 (new migration
    `2027_01_01_000001_handbook_alignment.php`); (b) §7.3.5(1) stricter downgrade block kept,
    THROW 51319 and the instructor validation message now cite the handbook; no attendance or
    GWA/honors logic added (none exists; docs/copy only). Tests first: new AcademicStructureTest
    cutoff-cap tests (accept at deadline+14d, reject at +14d+1min, procedure-level rejection)
    + GradeChangeWorkflowTest handbook-citation assertion; legacy 21-day cutoff fixtures updated.
    No merge/push/dev sync; deployment on hold. Still open: INC, rounding rule, #1/#8/#9/#11
    optional institutional answers, formal UAT sign-off on deployed HTTPS.

83. **[CLOSE-OUT EVIDENCE 2027-01-01 — branch `docs/close-out-evidence`, from `main @ fe05fbe`]
    Handover refresh + auditor walkthrough/deactivation + slip key rotation exercise +
    `totp_action_hash` binding on GRADE_CHANGE_APPROVED.** Checkpoint tag
    `checkpoint/pre-closeout-evidence`; synthetic data only; no merge/push/dev sync; deployment
    on hold; human-interaction hold respected (nothing prompted/contacted).
    - **FINAL_HANDOVER.md refreshed** to current state (408 tests / 6652 assertions at fe05fbe;
      CI run 53168094100 green, 92.96% lines 4490/4830; interactive UAT complete incl. real
      Windows Hello ceremony — P0-02 evidence, formal sign-off open; Task 5 complete; handbook
      alignment 5 answered / 2 partial / 4 assumptions; remaining-open list A–D). Refresh date
      marked; original Stage 10 (2026-12-25) snapshot preserved verbatim at the end.
    - **Auditor walkthrough + account deactivation exercise (dev `bakas`, synthetic, live HTTP
      on `127.0.0.1:8000`):** temporary synthetic accounts created (user_ids 9 auditor
      `walkthrough.auditor@bakas.test`, 10 admin `walkthrough.admin@bakas.test`, 11 student
      target `walkthrough.target@bakas.test`). Auditor login (password + TOTP) → dashboard 200;
      `/auditor/ledger/verify` 200 "Chain valid"; `/auditor/security-events` 200; mutation
      attempts all **403** with no state change: POST `/registrar/departments`,
      POST `/admin/users`, POST `_method=PATCH` `/admin/users/11`, POST `/registrar/sections`,
      GET `/admin/users`. Admin login (password + TOTP) → `PATCH /admin/users/11` with
      `is_active=0`, reason, current password, fresh TOTP → redirect; DB: `is_active=0`,
      `session_epoch` 0→1; target's pre-existing session → 302 `/login` + "Your session is no
      longer valid"; fresh target login → 302 `/login` + generic "These credentials do not
      match our records."; audit rows **115–120** (`LOGIN_SUCCESS` 9/11/10, `USER_UPDATED`
      target 11 by procedure, `ADMIN_USER_UPDATED` target 11 details
      `is_active:false, sensitive_change:true, changed_fields:["is_active"]`, `LOGIN_FAILED`
      target 11); ledger chain still valid (5 events, unchanged). Cleanup: accounts 9–11 left
      inactive with randomized passwords, TOTP cleared, `must_change_password=1`; audit rows
      kept as evidence; original users 3–8 and slip 1 untouched. UAT_MATRIX item #6 → completed.
    - **Slip-signing key rotation exercise (dev/test keys only; no production keys exist):**
      live dev `bakas` in-memory rotation (v2 active + v1 retained): slip 1 (v1-signed, REVOKED)
      verifies as `revoked` before and after rotation; with v1 removed it fails closed
      (`invalid`); a new slip issued under v2 inside a rolled-back transaction
      (`signing_key_version=v2`, `version_no=2`) verifies `valid`; rollback restored slip/ledger
      counts and ledger head; `seq_grade_slip_id` restarted to next value 2. Automated proof:
      `KeyRotationTest::test_slip_signing_verifies_stored_v1_and_v2_versions_and_fails_when_old_key_is_removed`
      passes. Procedure: `SETUP_GUIDE.md` §11 (configure `SLIP_SIGNING_KEY_V2`, switch
      `SLIP_SIGNING_KEY_VERSION` to `v2`, keep old keys for verification; removing a key version
      historical slips reference fails verification closed).
    - **`totp_action_hash` binding on GRADE_CHANGE_APPROVED:** new procedure-only migration
      `2027_01_01_000002_totp_action_hash_binding.php` (no table/column change; migrations
      29→30). `usp_RecordGradeChangeDecision` still computes the BAKAS-TOTP-ACTION-V1 hash
      authoritatively, now rejects a caller-supplied `@totp_action_hash` mismatch (THROW 51354)
      and requires the APPROVE ledger payload to carry `payload.totp_action_hash` equal to the
      computed hash (`0x` lowercase hex; THROW 51355). `ChangeQueueController` computes the same
      hash via `App\Support\Grades\GradeChangeActionHash` (mirrors the SQL formula), includes it
      in the `GRADE_CHANGE_APPROVED` payload, and passes it to the procedure. Tests first:
      `GradeChangeWorkflowTest` +2 (`test_grade_change_approved_ledger_payload_binds_totp_action_hash`,
      `test_decision_procedure_rejects_mismatched_totp_action_hash`) — red before implementation,
      green after. Backfill NOT performed: historical `GRADE_CHANGE_APPROVED` events lack the
      field and historical approval rows (pre-P1-06) may have NULL `totp_action_hash`; documented,
      ledger history immutable.
    - **Gate:** full suite reconciled vs 408/6652 (this batch adds 2 tests; exact count in
      `IMPLEMENTATION_STATUS.md`); composer audit / npm audit / build / Pint / PHPStan / gitleaks /
      RouteInventory 4/1575; `bakas_test` restore 18 tables / 28 procedures / 27 EXECUTE / 1
      sequence UPDATE / 0 appender / 30 migrations; boundary Msg 229. Merge-readiness reported
      separately; dev `bakas` sync need reported separately.