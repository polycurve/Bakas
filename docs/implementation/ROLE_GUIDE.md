# BAKAS — Role Guide

Date: 2026-12-25. Companion to `FINAL_HANDOVER.md` and `SETUP_GUIDE.md`. Routes are relative to
`http://bakas.test`.

## Common sign-in and session rules

- Role dashboard: `/dashboard` shows only the signed-in role's scoped summary (empty when
  there is nothing actionable); approval queues link to the request review screen where
  decisions are recorded. Rows for sections with no assigned approver are labelled
  **Unassigned approver** and show no review action (the Registrar's Sections page or an
  Administrator must assign one first).
- Password policy: at least 15 characters; Argon2id is the default hash (existing bcrypt
  hashes verify and rehash on next login); common passwords are rejected on set/reset.
- Sign in at `/login` with email + password. Errors are generic (no account enumeration).
- Rate limit: 5 failed login attempts per 15 minutes.
- **Staff** (Instructor, Program Head, College Dean, VPAA, Registrar, Administrator, Auditor)
  must pass a second factor: first login goes to `/security/first-factor-enrollment` (QR/secret
  + confirm code + acknowledge recovery codes), then `/two-factor-challenge` (TOTP or one-time
  recovery code). TOTP codes are single-use per user step.
- **Students** sign in with password only at first; TOTP enrollment is optional at
  `/profile/security`.
- First login with `must_change_password=1` forces `/security/first-login-password` and then a
  fresh login.
- Sessions: 30-minute idle timeout; absolute lifetime 8 hours for staff, 12 hours for students
  (non-sliding). Logout at `POST /logout`.
- Password reset: `/password/email` → `/password/reset` (single-use token); after reset a fresh
  login is required.
- Account security at `/profile/security`: change password, rotate recovery codes (shown once),
  student TOTP enable/disable, passkey list.

## INSTRUCTOR

- **My sections** → `/instructor/sections` (only sections where `instructor_user_id` = you).
- **Formula versions** → `/instructor/sections/{section}/formulas`: create/update
  `WEIGHTED_COMPONENTS` via the structured component editor (code/label/maximum/weight rows;
  add/remove; weight total guarded to exactly 100.00%; JSON preview; `<noscript>` JSON
  textarea fallback). A version becomes non-editable once any SUBMITTED/FINAL entry uses it.
- **Gradebook** → `/instructor/sections/{section}/gradebook`: save drafts (NUMERIC scores per
  component → raw % scale 8, normalized % 1 decimal, SEAIT Table 7-2 grade; INC/DR store no
  numeric grade).
- **Review and submit sheet** → `GET /instructor/sections/{section}/submit` shows the
  attestation review screen (roster summary, formula version, missing/draft counts,
  attestation text + fresh 6-digit TOTP); `POST /instructor/sections/{section}/submit`
  locks all DRAFT entries to SUBMITTED and appends one `GRADE_SUBMITTED` ledger event per
  entry atomically.
- **Request correction** → `POST /instructor/grade-entries/{entry}/change-requests` on a
  SUBMITTED entry: reason code/text, proposed mark type/scores, and evidence (an uploaded
  PDF/JPG/JPEG/PNG ≤5 MB stored outside the webroot as `ev1:<uuid>.<ext>:<sha256>` or a
  non-empty recorded evidence reference).
- **Concerns**: view/respond to tickets for own sections at `/concerns/{ticket}` (cannot change
  grades).

## PROGRAM_HEAD

- Queue `/changes/queues/program-head` (PRE_DEADLINE requests; assigned section or department
  fallback). Program Head views mask the student reference (name and number) and label
  unassigned rows without a review link.
- Detail `/changes/{id}` is the review screen; record the decision there with
  `POST /changes/{id}/program-head-decision` (`RECOMMEND` / `REJECT`, reason, fresh TOTP).
  The decision form appears only for the assigned Program Head at the pending stage.
- Constraint: maker-checker by `person_key` — you cannot decide a request you requested or one
  already decided by the same `person_key`.

## COLLEGE_DEAN

- Queue `/changes/queues/college-dean` (requests RECOMMENDED by Program Head; assigned section
  or department fallback, with unassigned rows labelled and no review action).
- Detail `/changes/{id}` review screen; decide `POST /changes/{id}/college-dean-decision`
  (`APPROVE` / `REJECT`, reason, fresh TOTP).
- Same maker-checker constraint (independent `person_key` from requester and Program Head).

## VPAA

- Queue `/changes/queues/vpaa` (POST_DEADLINE requests inside the late-change cutoff).
- Detail `/changes/{id}` review screen; decide `POST /changes/{id}/vpaa-decision`
  (`APPROVE` / `REJECT`, reason, fresh TOTP); this decision finalizes the request as APPROVED.

## REGISTRAR

- Academic structure: `/registrar/departments`, `/registrar/terms`, `/registrar/subjects`,
  `/registrar/sections` (create/update; no deletes — historical records preserved). Deadlines are
  entered as UTC (`grade_submission_deadline_utc`, `late_change_cutoff_utc` ≥ deadline).
- Rosters: `/registrar/sections/{section}/enrollments` (add student, update status
  ENROLLED/DROPPED/WITHDRAWN/COMPLETED).
- Approved corrections: `/registrar/changes/approved-for-application`; apply with
  `POST /changes/{id}/apply` — requires an action-bound, one-use **passkey step-up** marker
  (`registrar.apply_grade_change`). Applies atomically, appends `GRADE_CHANGE_APPLIED`, supersedes
  valid slips.
- Grade slips: `/registrar/slips`; issue from the "Issue a grade slip" form (student + term
  selectors → `POST /registrar/slips`) or `POST /registrar/students/{student}/terms/{term}/slips`
  (both stream a PDF with QR + verification link once); revoke `POST /registrar/slips/{slip}/revoke`
  (reason + passkey step-up marker `registrar.revoke_slip`); re-download PDF at
  `/registrar/slips/{slip}/pdf` (Batch E-2.2: re-downloads carry the status
  watermark, completeness statement and verify URL/QR recovered from the
  encrypted token; snapshot is verified before rendering).
- Ledger verify: `/registrar/ledger/verify` — chain validity + current-grade reconciliation
  (read-only; never auto-repairs).
- Evidence: can download change-request evidence (sha256-verified) at
  `/changes/{id}/evidence`.

## STUDENT

- `/student/grades` — own grade entries only; `/student/grades/{entry}/history` shows ledger
  events for own entry.
- `/student/concerns` — open a concern for own enrollment (category + message); view own tickets
  and staff responses at `/concerns/{ticket}`.
- `/student/slips` — own slips and PDF (`/student/slips/{slip}/pdf`).
- No access to any other student's data or to any staff/registrar route (403).

## ADMINISTRATOR

- `/admin/users` — list/search metadata only (no grades).
- Create account (`/admin/users/create`): email, display name, allowlisted role; system
  generates a one-time 20-character temporary password (shown once) and sets
  `must_change_password=1`.
- Update account (`PATCH /admin/users/{user}`): role or active-status changes require
  current-password confirmation; cannot change own role/active status; last-admin demotion
  blocked.
- MFA reset (`POST /admin/users/{user}/mfa-reset`): requires reason + verified passkey step-up
  marker (`admin.mfa_reset` targeting that user); clears TOTP and deletes passkeys; audit
  `MFA_RESET`. The account's session epoch is bumped, so other sessions fail closed on their
  next request.
- Passkeys: register/delete own passkeys at `/profile/security` endpoints (Registrar and
  Administrator roles only). Browser WebAuthn ceremony JS is implemented
  (`public/js/passkey-ceremony.js`); step-up verification is presented as one guided flow and
  automatically resumes the matching protected action after successful verification. A real
  authenticator ceremony still requires a secure context (HTTPS or localhost) and has not been
  executed by a human yet (P0-02).

## AUDITOR

- Read-only views only: `/auditor/ledger/verify` (chain + reconciliation) and
  `/auditor/security-events` (audit metadata: occurred UTC, category, event, target, result,
  actor user id, IP masked last octet; omits `user_agent` and `details_json`; 50 per page).
- 403 on all write/admin routes (e.g. `/admin/users`).

## PUBLIC VERIFIER (no login)

- `GET /slips/verify/{token}` → `Valid` / `Superseded` / `Revoked` / `Invalid` only; no names,
  student numbers, or grades; `Cache-Control: no-store`, `Referrer-Policy: no-referrer`,
  `throttle:30,1`.
- `POST /slips/verify/{token}/compare` with plain-text `SUBJECT_CODE GRADE` lines →
  `Match` / `No match` only.

## What is intentionally NOT available

- No delete endpoints for academic records (audit/history preserved).
- No grade mutation from concern tickets.
- The deadlines/INC-DR tracker is implemented alert-only at `/registrar/deadlines`,
  `/instructor/deadlines`, `/student/deadlines`; no INC completion deadline is recorded or
  inferred and no automatic mark conversion is invented.
- Evidence uploads are malware-scanned only when `BAKAS_EVIDENCE_SCAN_COMMAND` is configured
  (fail-closed when configured; disabled by default; allowlist/size/private storage/sha256
  always apply).
- No human-certified WCAG audit; no load/scale test; no off-host restore drill.
