# BAKAS — Final Handover Summary

> **Refreshed 2027-01-01** (close-out evidence batch) to the current verified state.
> This replaces the original Stage 10 (2026-12-25) handover at the top of this file; the
> original snapshot is preserved verbatim under "Historical snapshot — Stage 10 (2026-12-25)"
> at the end of this document (dated history is not rewritten). Superseding records:
> `IMPLEMENTATION_STATUS.md`, `DECISION_REGISTER.md` (#77–#83), `REQUIREMENT_TRACEABILITY.md`,
> `UAT_MATRIX.md`, `VISUAL_VERIFICATION.md`, `README.md`, `SEAIT_DECISION_BRIEF.md`.

Date of refresh: 2027-01-01. App root: `C:\laragon\www\Bakas` (Laragon site `http://bakas.test`,
dev server `http://localhost:8000`). Git: `main` = `fe05fbe` (local branch `docs/close-out-evidence`
holds this batch; not merged/pushed without approval).

## Current verified state

- **Stack:** Laravel 13.x, PHP 8.4.29, SQL Server 2025 Developer (`127.0.0.1:1433`; dev `bakas`,
  test `bakas_test`; ODBC Driver 18; msphpsql 5.14.0 local / 5.13.3 CI baseline), Vite/Tailwind 4.
- **Schema:** 18 physical tables, 28 stored procedures, 27 EXECUTE grants + 1 sequence UPDATE
  grant (`dbo.seq_grade_slip_id`), 29 migrations at `main @ fe05fbe` (30 on this batch after the
  `usp_RecordGradeChangeDecision` TOTP-binding procedure migration; no table/column change).
- **Tests:** `php artisan test --compact` → **410 passed / 6673 assertions** on this branch
  (408 passed / 6652 assertions at `main @ fe05fbe`; this batch adds 2 regression tests /
  21 assertions).
- **CI:** GitHub Actions run **53168094100** on `main @ fe05fbe` — success (5m56s), coverage
  **92.96% lines (4490/4830)**, classes 38.33% (23/60), critical-module gate all 16 modules at or
  above floor. `composer audit` clean, `npm audit` 0, Pint, PHPStan level 5 (0 errors; 1 documented
  baseline), gitleaks over full history, RouteInventory 4/1575.
- **Task 2/3/4 of the human guide:** interactive synthetic UAT executed in dev `bakas`
  (2026-12-30/31; structure → formula → draft → TOTP-attested submit → concern → correction →
  PH/Dean TOTP approvals → Registrar passkey step-up apply → slip issue → public verify/compare →
  passkey revoke; ledger sequences 1–5 matched `ledger_head`; **real Windows Hello passkey
  ceremony** — P0-02 evidence accepted for dev; **formal SEAIT UAT sign-off on a deployed HTTPS
  host remains open**). Task 5 manual screen-reader/keyboard audit **complete 2027-01-01**
  (#80; both follow-up fixes re-checked on dev `localhost:8000`). Task 6 handbook alignment
  **2027-01-01** (#82): **5 answered** by the SEAIT Student Handbook 2026 (§7.1.3+§7.3
  attendance; §7.3.5 cutoff; §7.3.5(1)–(2) downgrade/re-exam; §7.3.5 Program Head title;
  §7.3.5 finality), **2 partial** (#2 Table 7-2 authoritative + rounding assumption; #3
  DR/GWA/honors recorded, INC open), **4 reversible assumptions** (#1, #8, #9, #11). Official
  reference copy: `docs/reference/SEAIT-Student-Handbook-2026.pdf`; brief:
  `SEAIT_DECISION_BRIEF.md`.
- **Close-out evidence (2027-01-01, this batch):** auditor read-only walkthrough + account
  deactivation exercise in dev `bakas` (UAT_MATRIX #6 → completed; evidence ids in
  `IMPLEMENTATION_STATUS.md`); slip-signing key rotation exercise (dev/test keys only; v1
  slips verify while retained, fail closed when removed, new v2 slip signs/verifies); TOTP
  action-hash bound into the `GRADE_CHANGE_APPROVED` ledger payload (caller/payload mismatch
  rejected by the procedure; historical events not backfilled — documented).

## Role capabilities implemented

| Role | Implemented |
|---|---|
| INSTRUCTOR | Assigned sections, formula versions (locked once grades use them), draft grades (NUMERIC/INC/DR), submit sheet (attestation + fresh TOTP → ledger events), request corrections with private evidence upload |
| PROGRAM_HEAD | Pre-deadline recommendation queue + RECOMMEND/REJECT with fresh TOTP (maker-checker by person_key); handbook title/role; delegation open |
| COLLEGE_DEAN | Pre-deadline approval queue + APPROVE/REJECT with fresh TOTP |
| VPAA | Post-deadline queue + APPROVE/REJECT with fresh TOTP (timely accepted requests stay processable) |
| REGISTRAR | Departments/terms/subjects/sections, rosters, approved-correction application (action-bound passkey step-up), grade slips issue/revoke (passkey step-up for revoke), ledger verify |
| STUDENT | Own grades + ledger history, concerns (own enrollments), own slips + PDF |
| ADMINISTRATOR | Account provision/update (allowlisted roles, temp password, `must_change_password`), deactivation/last-admin guard, MFA reset with passkey step-up; no grade access |
| AUDITOR | Read-only ledger verification and redacted security-events views (verified read-only; cannot mutate) |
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
`/changes/{id}/{program-head-decision,college-dean-decision,vpaa-decision}`, `/changes/{id}/evidence`.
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
  Current: 29 at `main @ fe05fbe` / 30 on this batch (procedure-only migration).
- Tests: `php artisan test --compact` (after tests run, re-apply provisioning 02 + gate 03 on `bakas_test`).
- Backup/restore drill record: `docs/implementation/BACKUP_RESTORE_DRILL.md`.
- Fresh disposable-DB drill record: `docs/implementation/DISPOSABLE_DB_DRILL.md`.
- Automated UAT matrix + human UAT checklist: `docs/implementation/UAT_MATRIX.md`.
- Setup/operations guide: `docs/implementation/SETUP_GUIDE.md`; role guide:
  `docs/implementation/ROLE_GUIDE.md`; decision brief: `SEAIT_DECISION_BRIEF.md`;
  official handbook: `docs/reference/SEAIT-Student-Handbook-2026.pdf`.
- On a brand-new database, bootstrap the `bakas_migration` DB user (`db_owner`) before the first
  `migrate`; run `02_configure_database.sql` + `03_grant_application_execute.sql` after migrate
  (see `SETUP_GUIDE.md` §5–6 and `DECISION_REGISTER.md` item 48).
- Env var reference (non-secret): `APP_NAME/URL`, `DB_CONNECTION=sqlsrv`, `DB_HOST/PORT/DATABASE`,
  `DB_USERNAME/DB_PASSWORD` (local secrets), `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE=false`
  (local dev overrides true in `.env` only), `LEDGER_HMAC_KEY_VERSION`, `LEDGER_HMAC_KEY_V1`,
  `SLIP_SIGNING_KEY_VERSION`, `SLIP_SIGNING_KEY_V1`, `SESSION_DRIVER=file`, `CACHE_STORE=file`,
  `QUEUE_CONNECTION=sync`. See `.env.example` for placeholders/comments.

## Remaining open items (as of 2027-01-01)

### A. Institutional policy answers (SEAIT / Privacy Officer; on hold)
- **INC rule** — handbook does not define INC completion/conversion (gate 3 partial stays open).
- **Rounding confirmation** — Table 7-2 bands authoritative; `ROUND_HALF_UP` to 1 decimal stays a
  documented assumption (gate 2 partial).
- **Program Head delegation/scope** — title/role answered; delegation rules open (gate 7).
- **Privacy Officer approval for public slip verification** — status-only page pending approval;
  disabled for real records until approved (gate 9 assumption).
- Optional confirmations of reversible assumptions: #1 passkey/TOTP split, #8 identity proofing /
  `person_key` linking, #11/#78 password reset for first-login accounts.

### B. Human verification / sign-off (on hold — human-interaction hold 2027-01-01)
- **Formal SEAIT UAT sign-off on a deployed HTTPS host** (P0-02 dev Windows Hello evidence
  accepted; formal closure still awaits sign-off).
- **Phone QR scan** on a reachable URL (LAN-IP override or deployed HTTPS).
- *(Task 5 screen-reader/keyboard audit — complete 2027-01-01. Auditor walkthrough + account
  deactivation exercise — completed in dev `bakas` 2027-01-01.)*

### C. Production / deployment readiness (on hold)
- Production hosting + HTTPS deployment with trusted SQL certificate (deployment on hold).
- Production evidence-scanner env (`BAKAS_EVIDENCE_SCAN_COMMAND`) — without it uploads stay
  quarantined/unscanned by design.
- Second-host / off-host restore drill (certificate-portability same-server drill executed only).
- Load/scale testing at production rates (NFR-01/NFR-10 unmeasured).
- DPO/PIA, penetration test, production hosting/ownership sign-off (institutional out-of-scope).

### D. Recorded engineering limitations
- Session revocation of other devices after password reset / admin MFA reset — not implemented
  (file sessions; 18-table cap).
- `GRADE_CHANGE_APPROVED` historical ledger events lack `totp_action_hash` in payload (no
  backfill; new events bind it and reject mismatches). Approval rows before P1-06 may be NULL.
- Slip-signing key rotation exercised with dev/test keys only; no production keys exist.
- GWA/honors computation not built (handbook rules recorded for future implementation); no
  attendance logic (policy recorded, none exists); no re-examination feature.
- Section-change reason capture and department-deactivation reference checks not implemented
  (`DECISION_REGISTER #32`).
- Design notes still flagged: SQL actor trust boundary (#11) and the 18-table cap (#12).
- 100k-event full timing not run; wide tables scroll beneath sticky actions at 1280px by design.
- This prototype is **not** production-ready or legally/standards certified; institutional
  approval and independent review are required before real academic data is used. Synthetic
  data only; public verification stays status-only and disabled for real records; deployment
  stays on hold (HUMAN-INTERACTION HOLD, Kirby, 2027-01-01).

---

## Historical snapshot — Stage 10 (2026-12-25)

> Preserved verbatim from the original `FINAL_HANDOVER.md` (Stage 10, 2026-12-25). Items marked
> "open" there were current at that date; many were closed later (see current state above and
> `IMPLEMENTATION_STATUS.md` / `DECISION_REGISTER.md`).

# BAKAS — Final Handover Summary (Stage 10, COMPLETE with recorded limitations)

> **Historical snapshot (Stage 10, 2026-12-25).** Counts and "open" items below describe the
> system at the end of Stage 10. Current state after Sprints A–D (304 tests / 4083 assertions,
> WebAuthn ceremony JS shipped, malware scan wiring, role dashboards, Vite assets, policies,
> security headers, key rotation, demo seeder) is recorded in `IMPLEMENTATION_STATUS.md`,
> `DECISION_REGISTER.md` (items 57–63), `UAT_MATRIX.md`, `ROLE_GUIDE.md`, and `README.md`.

Date: 2026-12-25. App root: `C:\laragon\www\Bakas` (Laragon site `http://bakas.test`).
References (handoff package + originals): `C:\laragon\BAKAS-References\Documents\handoff\`.
Git: local `master` only — **no remote, nothing pushed**.

## Stack and verification state

- Laravel 13.49.0, PHP 8.4.29 (ZTS, Apache `mod_php`), SQL Server 2025 Developer
  (`127.0.0.1:1433`, database `bakas`; test DB `bakas_test`; ODBC Driver 18; msphpsql 5.14.0).
- **18 physical tables** (15 application + `migrations` + `password_reset_tokens` + `passkeys`)
  and **27 stored procedures** (26 caller-facing + internal `usp_AppendLedgerEvent`).
- Test suite: `php artisan test --compact` → **154 passed, 1116 assertions** (all on SQL Server).
- `composer audit`: no advisories; `npm audit`: 0 vulnerabilities; Pint passed.
- Latest code commits: Stages 0–8 complete (with recorded gaps); Stage 9 core done
  (ledger/auditor views, evidence uploads, encrypted backup/restore drill, log-redaction review,
  static accessibility scan); Stage 10 done — automated UAT matrix + end-to-end lifecycle test
  (`tests/Feature/Stage10/EndToEndWorkflowTest.php`, 1 test / 86 assertions), fresh disposable-DB
  migrate → provision → rollback → re-migrate → UAT drill (`DISPOSABLE_DB_DRILL.md`), setup/role
  guides, README and traceability final revision. Human UAT, manual accessibility audit,
  browser/PDF/QR visual checks, malware scanning and off-host restore remain open (see below).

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
- Fresh disposable-DB drill record: `docs/implementation/DISPOSABLE_DB_DRILL.md`.
- Automated UAT matrix + human UAT checklist: `docs/implementation/UAT_MATRIX.md`.
- Setup/operations guide: `docs/implementation/SETUP_GUIDE.md`; role guide:
  `docs/implementation/ROLE_GUIDE.md`.
- On a brand-new database, bootstrap the `bakas_migration` DB user (`db_owner`) before the first
  `migrate`; run `02_configure_database.sql` + `03_grant_application_execute.sql` after migrate
  (see `SETUP_GUIDE.md` §5–6 and `DECISION_REGISTER.md` item 48).
- Env var reference (non-secret): `APP_NAME/URL`, `DB_CONNECTION=sqlsrv`, `DB_HOST/PORT/DATABASE`,
  `DB_USERNAME/DB_PASSWORD` (local secrets), `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE=false`
  (local dev overrides true in `.env` only), `LEDGER_HMAC_KEY_VERSION`, `LEDGER_HMAC_KEY_V1`,
  `SLIP_SIGNING_KEY_VERSION`, `SLIP_SIGNING_KEY_V1`, `SESSION_DRIVER=file`, `CACHE_STORE=file`,
  `QUEUE_CONNECTION=sync`. See `.env.example` for placeholders/comments.

## Known limitations / unresolved (see `DECISION_REGISTER.md` items 1–50)

- Policy gates still [OPEN] per handoff prompt §5 (3FA "final approval" wording, ROUND_HALF_UP
  conversion, INC/DR/GWA/honors, attendance conflict, correction cutoff semantics, downgrade rule,
  Program Head mapping, identity proof/person_key linking, public slip privacy approval,
  SUBMITTED vs FINAL). The prototype uses conservative defaults and synthetic data only.
- WebAuthn browser ceremony JS is built (`public/js/passkey-ceremony.js`: registration +
  action-bound step-up, verified in a real browser for loading/base64url/secure-context guard)
  but no ceremony has run against a real authenticator yet — it requires a secure context
  (HTTPS or localhost; plain-HTTP `bakas.test` exposes no `navigator.credentials`, verified
  2026-12-25). Slip PDF QR codes are now GD-rasterized PNGs (visual + decode verified; the
  previous inline-SVG QR was silently missing from Dompdf output — see
  `VISUAL_VERIFICATION.md`).
- Evidence uploads are malware-scanned when `BAKAS_EVIDENCE_SCAN_COMMAND` is configured
  (`EvidenceScanner` service, fail-closed: infected/unavailable reject before any row or stored
  file exists, audit `EVIDENCE_SCAN_REJECTED`); it is disabled by default — production must set
  the command (e.g. Defender MpCmdRun). Allowlist, 5 MB limit, randomized names outside
  webroot, and sha256 verification on download always apply.
- Session revocation of other devices after password reset/MFA reset not implemented
  (file-backed sessions; adding a sessions table would breach the 18-table cap).
- `GRADE_CHANGE_APPROVED` ledger event is now emitted on final Dean/VPAA APPROVE (inside
  `usp_RecordGradeChangeDecision`, same transaction); `totp_action_hash` is still passed NULL.
- Formula editor is structured (component rows + add/remove + weight total + JSON preview;
  `<noscript>` JSON fallback); multiple active formula versions possible (highest version_no
  selected); GWA/honors deferred.
- Stage 9/10 still open: manual screen-reader audit (axe-core 0 violations on 6 pages +
  static label/lang scan + keyboard/360px checks + headless-Chrome screenshots passed; see
  `VISUAL_VERIFICATION.md`), CI runner outside this machine (local gate `scripts/ci.ps1`
  passes; `scripts/browser-smoke.ps1` provided), true second-host restore
  (certificate export/import portability drill executed locally — `BACKUP_RESTORE_DRILL.md`),
  load/scale testing at production rates (dev-machine probes + ledger timing recorded;
  `MissingAppKeyException` concurrency defect mitigated by production `config:cache` — verified
  200/200, see `SETUP_GUIDE.md` §7), real-authenticator WebAuthn
  ceremony (secure-context localhost proof done), human UAT sign-off (automated UAT matrix
  passed). FR-18 deadlines/INC tracker is implemented alert-only (`/registrar/deadlines`,
  `/instructor/deadlines`, `/student/deadlines`). Slip issue form shipped
  (`POST /registrar/slips`); honest-grade dedup.
- Automated Stage 10 evidence: `EndToEndWorkflowTest` (1 test / 86 assertions) and
  `DISPOSABLE_DB_DRILL.md`; human UAT checklist in `UAT_MATRIX.md` not executed.
- This prototype is **not** production-ready or legally/standards certified; institutional
  approval and independent review are required before real academic data is used.
