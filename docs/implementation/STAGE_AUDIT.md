# BAKAS — Stage Audit (Stage 0 → current)

> **Historical snapshot (2026-12-25).** Inventory counts, test counts (154/1116) and gaps
> below reflect the audit date (Stage 10). Subsequent Sprint A–D work is recorded in
> `IMPLEMENTATION_STATUS.md`, `DECISION_REGISTER.md` (items 57–63) and
> `REQUIREMENT_TRACEABILITY.md` addenda.

Date: 2026-12-25. Method: every blueprint claim (Master Registry v1.0 + blueprint
Sections 8–12) was compared against the built system with fresh commands — route
list, view/controller inventory, live SQL Server object counts, and the test
suite. Prior stage records live in `IMPLEMENTATION_STATUS.md`; this audit
independently re-verifies them and records what is still missing.

## Verified inventory (commands run 2026-12-25)

| Item | Verified value |
|---|---|
| Application routes (`route:list --except-vendor`) | 90 (89 at first audit + `POST /registrar/slips` issue form) |
| Blade view files | 39 |
| Controllers | 24 concrete + base |
| Support/domain classes | 13 (Auth ×4, Grades ×2, Ledger ×4, Slips, Audit, Evidence) |
| SQL Server tables (`bakas`) | 18 physical (15 business + `migrations` + `password_reset_tokens` + `passkeys`) |
| Stored procedures | 27 (26 caller-facing + internal `usp_AppendLedgerEvent`) |
| Migrations applied | 20 |
| Seeded users in dev DB | 0 (first administrator is bootstrapped per `SETUP_GUIDE.md` §8) |
| Test suite | 154 passed, 1116 assertions (after the auth/landing design pass — §6 re-run note) |

## 1. Stage-by-stage verdicts

| Stage | Blueprint expectation | Verdict | Evidence |
|---|---|---|---|
| 0 Greenfield prep | Laragon/PHP/SQL Server baseline, skeleton, git | **Complete** | `ENVIRONMENT_BASELINE.md`; Laravel 13.49, SQL Server 2025, composer/npm audit clean |
| 1 Foundation | Health endpoint, test DB, vhost | **Complete** | `/health` live (`database: ok`); `HealthCheckTest` |
| 2 Schema + least privilege | 15 tables, constraints, 26-procedure gate, DENY direct DML | **Complete** | 18 tables / 27 procedures counted live; `SchemaTest`, `PermissionBoundaryTest` (runtime login denied Msg 229, confirmed again in disposable-DB drill) |
| 3 Auth/accounts/authorization | Fortify login, staff TOTP, admin management, passkeys, audit | **Complete with recorded limitations** | `LoginFlowTest`, `Stage3CompletionTest`, `UserAccountProceduresTest`; limitations: real-authenticator ceremony not executed (HTTPS/localhost proof done), no cross-device session revocation (file sessions, table cap) |
| 4 Academic structure | Registrar CRUD + rosters via procedures | **Complete with recorded gaps** | `AcademicStructureTest`; gaps: section-update reason not captured (procedure has no reason parameter), department deactivation reference checks absent |
| 5 Formula engine + gradebook | Versioned formulas totaling 100.00, conversion, drafts | **Complete with recorded gaps** | `FormulaEngineTest`, `GradeConversionTest` (all 21 bands), `GradebookTest`; gaps: JSON-textarea formula editor, `ROUND_HALF_UP` pending Registrar confirmation, GWA/honors deferred (policy) |
| 6 Submission + ledger | Attestation + fresh TOTP, atomic lock, HMAC chain + verifier | **Complete with recorded gaps** | `GradeSubmissionTest`, `LedgerCanonicalizationTest`; gaps closed later: verify UI shipped in Stage 9 |
| 7 Correction workflow | Request → PH → Dean/VPAA → Registrar apply, maker-checker | **Complete with recorded gaps** | `GradeChangeWorkflowTest`; gap: `GRADE_CHANGE_APPROVED` ledger event not emitted (see §4) |
| 8 Portal/concerns/slips/public verify | Student-own portal, tickets, signed slips, minimal-disclosure verify | **Complete with recorded gaps** | `SlipsAndPortalTest` + visual/QR decode verification; gaps: no slip-issue UI form, re-download PDFs omit QR (raw token never stored), compare is plain text |
| 9 Audit/hardening/UI/a11y | Auditor views, evidence uploads, backup drill, 24-screen + accessibility pass | **Partial → substantially complete** | Ledger/auditor views, evidence uploads + malware-scan wiring, encrypted backup/restore drill, log-redaction scan, axe 0-violations on 6 pages, headless screenshots, design system now applied (see §3); still open: manual screen-reader audit, CI browser suite (smoke script provided) |
| 10 Verification + handover | Full suite/audits, fresh-DB drill, UAT matrix, guides | **Complete (automated scope)** | `EndToEndWorkflowTest`, `DISPOSABLE_DB_DRILL.md`, `UAT_MATRIX.md`, guides; human UAT sign-off outstanding |

## 2. Functional requirements (FR-01 – FR-20)

All 20 FRs have working implementations with automated evidence, except where
noted. Detail per FR lives in `REQUIREMENT_TRACEABILITY.md`.

| FR | Verdict | Note |
|---|---|---|
| FR-01 Authenticate + protected session | Implemented | Generic login errors, throttling, idle/absolute session policy |
| FR-02 Staff MFA enforcement | Implemented, human-gated finish | TOTP enrollment/challenge/replay protection complete; passkey **browser ceremony JS built**, real-authenticator execution pending (needs HTTPS/localhost + human gesture) |
| FR-03 Admin account management | Implemented | Allowlist, anti-self-escalation, last-admin guard; admins have no grade access |
| FR-04 Departments/terms/subjects/sections | Implemented | Gaps in §1 Stage 4 |
| FR-05 Enrollments/rosters | Implemented | Duplicate + non-student rejection tested |
| FR-06 Versioned formulas | Implemented | Weights must total exactly 100.00; lock-after-use enforced |
| FR-07 Scores + provisional grade | Implemented | SEAIT Table 7-2 conversion; rounding convention `[OPEN]` with Registrar |
| FR-08 Attested submission | Implemented | Atomic lock + ledger append, fresh TOTP |
| FR-09 Correction request | Implemented | Window routing, prohibition tests, evidence upload + scan |
| FR-10 PH recommendation | Implemented | Maker-checker by `person_key` |
| FR-11 Dean approval | Implemented | Fresh TOTP; independence enforced |
| FR-12 VPAA post-deadline | Implemented | Cutoff/intake rules tested |
| FR-13 Apply approved correction | Implemented | Passkey step-up marker (server-side verified); `GRADE_CHANGE_APPROVED` ledger event missing (§4) |
| FR-14 Student grades/history | Implemented | Ownership/IDOR tests |
| FR-15 Term grade slip | Implemented | One valid slip per student/term; issue is route-only (no UI form) |
| FR-16 Public verification | Implemented | Status-only disclosure, throttled, no-store headers; privacy approval pending institutionally |
| FR-17 Grade concerns | Implemented | Cannot mutate grades (tested) |
| FR-18 Deadlines + INC tracker | Implemented (alert-only) | Ships §10.5 semantics: no invented INC deadline/conversion |
| FR-19 Ledger verification + reconciliation | Implemented | Chain + current-state mismatch detection; timing measured at 1k/5k events |
| FR-20 Audit events + restore evidence | Implemented (local scope) | Redacted auditor views; encrypted backup + restore drill done locally, off-host restore outstanding |

## 3. Screens and design/UI (the gap you spotted)

Every one of the 24 registry screens has a functional equivalent:

| # | Screen | Implemented as |
|---|---|---|
| 01 Login | `auth/login` | Full (branded split-screen shell, identity mark, show/hide password toggle, forgot link, help text; `AuthDesignTest`; landing page at `/` likewise branded) |
| 02 2FA challenge | `auth/two-factor-challenge` | Full |
| 03 Password recovery | `auth/forgot-password`, `auth/reset-password` | Full |
| 04 First-login / MFA gate | `auth/first-login-password`, `auth/first-factor-enrollment` (+acknowledge) | Full (two-step) |
| 05 Account security | `profile/security` | Full (+ passkey ceremony JS) |
| 06 Role dashboard | `dashboard` | Full (role-aware shell/nav) |
| 07 Admin account management | `admin/users/index|create` | Full |
| 08 User detail / MFA admin | `admin/users/show` | Full |
| 09 Department + subject catalog | `registrar/departments`, `registrar/subjects` | Full (split across two pages) |
| 10 Term management | `registrar/terms` | Full |
| 11 Section + deadline management | `registrar/sections` (+ FR-18 tracker) | Full |
| 12 Roster and enrollment | `registrar/sections/enrollments` | Full |
| 13 Instructor gradebook | `instructor/sections/gradebook` | Full |
| 14 Encoding + formula configuration | gradebook (encoding) + `instructor/sections/formulas` | Full (structured component editor rows + add/remove + weight-total guard + JSON preview, `<noscript>` fallback) |
| 15 Submission + attestation | Submission panel inside the gradebook | Partial: embedded in screen 13, not a separate confirmation screen |
| 16 Grade-change request | Correction forms in gradebook | Full |
| 17 PH recommendation queue | `changes/queue` (PH) | Full |
| 18 Dean/VPAA workspace | `changes/queue` + `changes/show` | Full |
| 19 Registrar execution | `changes/registrar-approved` | Full (+ step-up partial) |
| 20 Student portal + history | `student/grades/index|history` | Full |
| 21 Concern tickets | `student/concerns`, `concerns/show` | Full |
| 22 Slip management/issuance | `registrar/slips`, `student/slips` | Full: issue form (student + term) on `registrar/slips` calling `POST /registrar/slips`; re-downloads omit QR by design (raw token never stored) |
| 23 Public verification | `slips/verify` | Full (status-colored per §9.6) |
| 24 Ledger verification + audit explorer | `ledger/verify`, `auditor/security-events` | Full |

**Design system status (honest):** the blueprint's §9 design system (forest-green
tokens, 248px sidebar shell, status semantics) existed only as a document — the
built UI used plain unstyled-by-design CSS (blue buttons, top bar) with **no
DESIGN.md in the repo**. That is now fixed at the shell/token level:
`DESIGN.md` (repo root) documents the system, and the three layouts
(authenticated sidebar shell — measured 248px / `#123B2A` live — auth card, and
public verify page) implement the blueprint tokens. Remaining deviations,
recorded in `DESIGN.md`: centralized CSS instead of Tailwind utilities (no
runtime build), system font stack instead of Poppins (blueprint-sanctioned
fallback), no Lucide iconography yet, status chips limited to alerts and the
verify page (text-first everywhere else), simplified mobile collapse (no
drawer). A visual redesign pass (icons, chips, dedicated attestation screen) is the
recommended next UI task. Later on 2026-12-25 the two public entry points were designed:
`/` is now a branded BAKAS landing page (previously Laravel's default welcome page) and the
auth flows use a branded split-screen shell (identity panel + form card, show/hide password,
forgot link, security help) — see `DESIGN.md` §5 and `AuthDesignTest`.

## 4. Implementation gaps found by this audit — status after the 2026-12-25 solo pass

1. **`GRADE_CHANGE_APPROVED` ledger event not emitted** — **RESOLVED 2026-12-25.** Final
   Dean/VPAA APPROVE now appends the event in the same transaction inside
   `usp_RecordGradeChangeDecision` (ownership chain, optional ledger params). Workflow + E2E
   tests assert the 3-event happy chain GRADE_SUBMITTED → GRADE_CHANGE_APPROVED →
   GRADE_CHANGE_APPLIED. `totp_action_hash` binding remains a separate `[OPEN]` item.
2. **Slip issuance has no UI form** — **RESOLVED 2026-12-25.** `POST /registrar/slips`
   (`registrar.slips.store`) + "Issue a grade slip" form (student/term selectors, PDF opens in
   a new tab) on `registrar/slips/index`; `SlipsAndPortalTest` 6 tests.
3. **Formula editor is a JSON textarea** — **RESOLVED 2026-12-25.** Structured component rows
   (add/remove, code/label/max/weight, weight total in exact hundredths with submit guard, JSON
   preview) in `partials/formula-components.blade.php` + `public/js/formula-editor.js`, with a
   `<noscript>` JSON fallback; server validation unchanged; browser-verified JS logic.
4. **Attestation is embedded, not a dedicated confirmation screen** (Screen 15) — open,
   cosmetic (functionally complete).
5. **Design polish** (Lucide icons, status chips beyond alerts/verify, tablet drawer) — open,
   cosmetic, per `DESIGN.md` deviations.
6. **Certificate-portability restore drill** — **EXECUTED 2026-12-25** (export cert+key → drop
   cert → restore fails → re-import → verify + disposable restore 18/27 → cleanup; see
   `BACKUP_RESTORE_DRILL.md`). Off-host *second-server* restore still not executed.
7. Local CI gate `scripts/ci.ps1` (Pint test-mode, suite, composer audit, test-DB restore,
   browser smoke) — **EXECUTED exit 0**. An independently configured runner (GitHub Actions)
   is still open.
8. **Human-gated / open (unchanged):** real-authenticator WebAuthn ceremony, manual
   screen-reader audit, human UAT sign-off, SEAIT policy gates (rounding, INC rules,
   slip-disclosure privacy approval, Program Head mapping), production-rate load testing,
   `totp_action_hash` binding, cross-device session revocation, true second-host restore.

## 5. Cross-cutting checks re-verified

- Database boundary: runtime login SELECT-only + DENY direct DML; EXECUTE on
  exactly 26 procedures; internal ledger-append procedure ungranted (disposable
  drill + `PermissionBoundaryTest`).
- Ledger: chain verification + reconciliation detect tampering without
  auto-repair (tested at unit, feature, and 1k/5k synthetic scale).
- Audit: sensitive-key rejection at the database procedure; auditor view masks
  IPs and omits user-agent/details (tested).
- Secrets: only `.env.example` placeholders tracked; keys live in gitignored env.

## 6. Method and re-run note

Commands behind this audit: `php artisan route:list --except-vendor` (89 at first audit,
90 after the slip issue form route),
view/controller inventories, `sqlcmd` object counts on `bakas`, headless-Chrome
screenshots + axe-core runs (see `VISUAL_VERIFICATION.md`), and
`php artisan test --compact`. Suite count cited (154 tests / 1116 assertions) is from
`scripts/ci.ps1` (exit 0) after the 2026-12-25 solo pass (gaps 1–3, 6–7) and the
auth/landing design pass (`AuthDesignTest`).
