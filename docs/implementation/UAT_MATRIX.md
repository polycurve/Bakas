# BAKAS — UAT Matrix (Stage 10)

Date: 2026-12-25. Automated UAT evidence mapped to executable tests. **This is automated
verification with synthetic data, not human user-acceptance sign-off.** Human UAT with SEAIT
personnel remains a prerequisite before institutional use.

Full suite at the Sprint D docs pass: `php artisan test --compact` → **304 passed, 4083
assertions** (SQL Server `bakas_test`, exit 0); `npm run build` exit 0; Pint passed;
`composer audit` clean; `npm audit` 0. (This supersedes the Stage 10 snapshot of 154/1116;
see `IMPLEMENTATION_STATUS.md` for the Sprint A–D history.)

## End-to-end lifecycle drill

`tests/Feature/Stage10/EndToEndWorkflowTest.php` — **1 test / 89 assertions**, a single
continuous HTTP lifecycle on a freshly migrated database (also executed against the disposable
`bakas_drill` database; see `DISPOSABLE_DB_DRILL.md`):

| # | Scenario | Acting role | Route(s) | Asserted outcome |
|---|---|---|---|---|
| 1 | Create department, term, subject, section; enroll student; roster view | REGISTRAR | `/registrar/{departments,terms,subjects,sections}`, `/registrar/sections/{id}/enrollments` | Persisted; roster page shows student number |
| 2 | Create versioned weighted formula (30/30/40 = 100.00); save draft scores 89 | INSTRUCTOR | `/instructor/sections/{id}/formulas`, `PUT …/grade-draft` | DRAFT entry `89.00000000` / `89.0` / `1.9` |
| 3 | Submit grade sheet with attestation + fresh TOTP | INSTRUCTOR | `POST /instructor/sections/{id}/submit` | Entry `SUBMITTED`; 1 `GRADE_SUBMITTED` ledger event; chain valid |
| 4 | View own grades; open concern; instructor resolves without grade change | STUDENT → INSTRUCTOR | `/student/grades`, `/student/enrollments/{id}/concerns`, `/concerns/{ticket}` | Grade unchanged `89.00000000`; ticket `RESOLVED` |
| 5 | Request correction with private evidence upload; authorized download | INSTRUCTOR, REGISTRAR | `POST /instructor/grade-entries/{id}/change-requests`, `GET /changes/{id}/evidence` | `PRE_DEADLINE` request, old `1.9` → proposed `1.4`, `ev1:` reference regex, evidence downloadable |
| 6 | Program Head recommends; College Dean approves (fresh TOTP each) | PROGRAM_HEAD, COLLEGE_DEAN | `/changes/{id}/program-head-decision`, `/changes/{id}/college-dean-decision` | `RECOMMENDED` → `APPROVED` |
| 7 | Apply approved correction — blocked without step-up; succeeds with one-use marker | REGISTRAR | `POST /changes/{id}/apply` | `APPLIED`; grade `95.00000000` / `95.0` / `1.4`; 2 ledger events; chain valid; reconciliation clean |
| 8 | Student ledger history shows both events | STUDENT | `/student/grades/{entry}/history` | Shows `GRADE_SUBMITTED`, `GRADE_CHANGE_APPLIED` |
| 9 | Issue slip (PDF over HTTP) and token-bearing slip; public verify + compare | REGISTRAR → PUBLIC | `/registrar/students/{id}/terms/{id}/slips`, SlipService::issue, `/slips/verify/{token}`, `…/compare` | `%PDF` stream; public `Valid`; compare `Match` / `No match` |
| 10 | Ledger verify and redacted security events | AUDITOR | `/auditor/ledger/verify`, `/auditor/security-events` | `Chain valid`; events page 200 |

## Requirement coverage matrix (automated evidence)

| FR | Requirement | Primary automated evidence | Status |
|---|---|---|---|
| FR-01 | Authenticate user, protected session | `Auth/LoginFlowTest` (16), `Auth/Stage3CompletionTest` (17) | Implemented (recorded limitations) |
| FR-02 | Enroll/enforce staff MFA | `Auth/LoginFlowTest` TOTP enrollment/challenge/replay; `Stage3CompletionTest` student TOTP; `GradeChangeWorkflowTest` fresh TOTP decisions; `HardeningTest` recovery-code path | Implemented server-side + WebAuthn ceremony JS (`passkey-ceremony.js`); real-authenticator ceremony human-pending (P0-02) |
| FR-03 | Admin account management | `UserAccountProceduresTest` (10), `Stage3CompletionTest` admin tests | Implemented |
| FR-04 | Departments, terms, subjects, sections | `Registrar/AcademicStructureTest` (8), `EndToEndWorkflowTest` | Implemented (recorded gaps: no update reason, no deactivation reference check) |
| FR-05 | Enrollments and rosters | `Registrar/AcademicStructureTest`, `EndToEndWorkflowTest` | Implemented |
| FR-06 | Versioned grading formula | `Unit/FormulaEngineTest` (9), `Instructor/GradebookTest` (9) | Implemented |
| FR-07 | Component scores, provisional grade | `Unit/GradeConversionTest` (7, all 21 SEAIT bands), `Instructor/GradebookTest` | Implemented (`ROUND_HALF_UP` pending Registrar confirmation) |
| FR-08 | Submit/lock grade sheet with attestation | `Ledger/GradeSubmissionTest` (8), `EndToEndWorkflowTest` | Implemented |
| FR-09 | Request justified grade correction | `Changes/GradeChangeWorkflowTest` (8), `Stage9/EvidenceUploadTest` (3), `EndToEndWorkflowTest` | Implemented |
| FR-10 | Program Head recommendation | `Changes/GradeChangeWorkflowTest` | Implemented |
| FR-11 | College Dean approval | `Changes/GradeChangeWorkflowTest` | Implemented |
| FR-12 | VPAA post-deadline decision | `Changes/GradeChangeWorkflowTest` | Implemented |
| FR-13 | Apply approved correction | `Changes/GradeChangeWorkflowTest`, `EndToEndWorkflowTest`, `GradeChangeApplyIntegrityTest` | Implemented (`GRADE_CHANGE_APPROVED` ledger event emitted on final approval; `totp_action_hash` computed authoritatively in the decision procedure and bound into the ledger payload; caller/payload mismatch rejected 51354/51355; component content hash + slip supersession) |
| FR-14 | Student own grades/history | `Stage8/SlipsAndPortalTest` (5), `EndToEndWorkflowTest` | Implemented |
| FR-15 | Issue term grade slip | `Stage8/SlipsAndPortalTest`, `EndToEndWorkflowTest`, `SlipIssuanceIntegrityTest` | Implemented (issue form at `/registrar/slips` streams PDF with QR + one-time verification link; re-download omits QR — recorded) |
| FR-16 | Public slip verification | `Stage8/SlipsAndPortalTest`, `EndToEndWorkflowTest` | Implemented (minimal disclosure; SEAIT/Privacy approval pending) |
| FR-17 | Grade concerns | `Stage8/SlipsAndPortalTest`, `EndToEndWorkflowTest` | Implemented |
| FR-18 | Deadlines / INC-DR tracker UI | `Stage10/DeadlineTrackerTest` (4 tests / 31 assertions — late flag, INC register, instructor/student scoping, role 403s); routes `/registrar/deadlines`, `/instructor/deadlines`, `/student/deadlines` | Implemented alert-only (no INC completion/conversion policy invented) |
| FR-19 | Ledger verification + reconciliation | `Stage9/AuditViewsTest` (3), `Ledger/GradeSubmissionTest`, `EndToEndWorkflowTest` | Implemented |
| FR-20 | Audit events + restore evidence | `Stage9/AuditViewsTest`, `Stage9/EvidenceUploadTest`, `BACKUP_RESTORE_DRILL.md`, `DISPOSABLE_DB_DRILL.md` | Implemented (restore drill local; off-host restore not executed) |

Other suites: `SchemaTest`, `PermissionBoundaryTest`, `UserAccountProceduresTest`,
`Unit/LedgerCanonicalizationTest`, `HealthCheckTest`, plus the Sprint A–D security/quality
suites (`PasswordPolicyTest`, `RoleDashboardScopeTest`, `StatusPresentationTest`,
`WorkflowUxTest`, `FrontendFoundationTest`, `CsrfProtectionTest`, `XssEscapingTest`,
`ConcurrencyTest`, `CiConfigurationTest`, `HygieneConfigurationTest`, `DemoSeederTest`,
`HardeningTest`, `PoliciesTest`, `KeyRotationTest`, and the C-1 integrity suites). The
default framework ExampleTests were removed in P2-01.

## Non-functional / controls status

| Item | Evidence | Status |
|---|---|---|
| NFR-03 Integrity (atomic grade + ledger) | `Ledger/GradeSubmissionTest`, `Changes/GradeChangeWorkflowTest` | Verified by tests |
| NFR-04 Confidentiality (no cross-student access) | `Stage8/SlipsAndPortalTest`, `Instructor/GradebookTest` 403s | Verified by tests |
| NFR-05 Authentication (password+TOTP; passkey step-up) | `Auth/*`, `Changes/GradeChangeWorkflowTest`, `Stage8/SlipsAndPortalTest`, `PasskeyCeremonyUiTest`, `HardeningTest` | Verified server-side + browser JS load/helpers; **real-authenticator ceremony not executed** (needs HTTPS/localhost; P0-02 human-blocked) |
| NFR-06 Usability / NFR-07 Accessibility | Static scan + C-2/P2-06 improvements: status labels/badges, destructive confirmations, skip link, aria-current nav, `aria-invalid`/`aria-describedby` form errors; Sprint D 0b pass: `agent-browser` embedded axe-core 4.12.1 audited 23 pages (login, public verify, all 8 role dashboards, key screens) with **0 violations / 0 incomplete** | Static + automated axe pass; **no manual screen-reader/WCAG 2.2 AA audit** |
| NFR-02 Availability/recovery | `BACKUP_RESTORE_DRILL.md` (AES-256 encrypted backup, `RESTORE VERIFYONLY WITH CHECKSUM`, disposable restore 18/27) | Drilled locally; RPO/RTO not measured; off-host restore with exported certificate not executed |
| NFR-01 / NFR-09 / NFR-10 performance, browsers, scale | Sequential probe ≈390–490ms steady; concurrent probe (10 workers×100, dev Apache): /health 84/100 ok p95 2576ms, /login 88/100 p95 1682ms, public verify mostly 429 by design (throttle:30,1); intermittent `MissingAppKeyException` 500s under concurrency mitigated by production `config:cache`; ledger timing 1k≈95ms, 5k≈235ms warm (100k not executed); Sprint D 0b browser smoke content assertions passed and 21 evidence screenshots captured (login/dashboards/key screens) | **Not measured at scale / NFR-01 not claimed** (dev-machine evidence only; browser smoke content assertions run locally, not yet automated in GitHub Actions; no load test) |
| NFR-11 Privacy | Synthetic data only; public verify shows validity only | Verified by tests |
| NFR-12 Security checklist | Permission boundary, sensitive-key redaction, log-redaction scan (0 `Log::`/`logger(`/`error_log(` in app) | Partial — no formal OWASP ASVS 5.0 audit |
| Controls needing manual/external work | Malware scanning wired config-gated (`EvidenceScanWiringTest` 5 tests + real Defender proof; `MALWARE_SCANNING.md`), human UAT, SEAIT policy approvals, hidden grading UI check | **Open** (human items) |

## Human UAT checklist

**Status 2026-12-31 — dev synthetic UAT run recorded (formal SEAIT reviewer sign-off remains
open):** executed in dev `bakas` with synthetic data on 2026-12-30/31 following
`HUMAN_TESTING_GUIDE.md` Tasks 1–4 (evidence, audit ids, ledger hashes and findings are in
`DECISION_REGISTER.md` #77).

- **1–4 — completed:** term/subject/section + roster; formula + draft + attested TOTP
  submission; student grades + concern + instructor resolution; correction request +
  PH/Dean TOTP approvals (distinct `person_key`s) + Registrar **real Windows Hello passkey
  step-up** apply (not simulated).
- **5 — partial:** desktop public verify completed (Valid; compare `IT101 1.4` Match /
  `IT101 1.9` No match; bad token Invalid; optional passkey-stepped-up revoke → Revoked).
  The phone-camera QR scan was not run because local `APP_URL=http://localhost:8000` is not
  reachable from a phone; run it on the deployed public HTTPS URL (or LAN-IP override).
- **6 — completed 2027-01-01 (dev `bakas`, synthetic):** Administrator provisioning (PH/Dean
  accounts) + MFA reset with passkey step-up completed 2026-12-30/31. Auditor read-only
  walkthrough + account deactivation exercised 2027-01-01 (agent-alone, dev `bakas` synthetic;
  `DECISION_REGISTER.md` #83): auditor login (TOTP) → `/auditor/ledger/verify` "Chain valid" and
  `/auditor/security-events` 200; mutation attempts `/registrar/departments`, `/admin/users`,
  `PATCH /admin/users/11`, `/registrar/sections` (POST) and `/admin/users` (GET) all 403 with no
  state change. Admin deactivated synthetic `walkthrough.target@bakas.test` via
  `PATCH /admin/users/11` (current password + fresh TOTP + reason): `is_active=0`,
  `session_epoch` 0→1; the target's existing session was redirected to login ("Your session is
  no longer valid"); a fresh login was rejected with the generic error; audit rows 115–120
  recorded (`LOGIN_SUCCESS`×3, `USER_UPDATED`, `ADMIN_USER_UPDATED` `is_active:false`,
  `LOGIN_FAILED`); ledger chain remained valid (5 events). Temporary synthetic accounts 9–11
  left inactive (randomized passwords, TOTP cleared); audit rows kept.
- **7 — completed 2027-01-01:** manual keyboard + screen-reader walkthrough at 360px and
  desktop (Task 5, `DECISION_REGISTER.md` #80); both follow-up fixes (combined Student
  combobox, `Escape` focus restoration) re-checked by the tester on dev `localhost:8000`.

1. Registrar creates a real-format term/subject/section and enrolls a synthetic student.
2. Instructor creates a formula in the UI (structured component editor) and saves drafts;
   submit with an authenticator-app TOTP.
3. Student views grades, raises a concern, and confirms history shows both ledger events.
4. Instructor records evidence and requests a correction; PH/Dean approve with TOTP (two
   different `person_key` holders); Registrar completes a **real browser WebAuthn step-up**
   (HTTPS or localhost; real Windows Hello ceremony recorded in dev UAT 2026-12-31).
5. Registrar issues a slip, scans the QR with a phone, confirms the public page shows only
   validity, and compares printed lines.
6. Auditor verifies chain + views security events; Administrator provisions/deactivates an
   account and resets MFA with step-up.
7. Accessibility walkthrough with keyboard only + screen reader (NVDA/TalkBack) at 360px and
   desktop widths.
