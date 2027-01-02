# BAKAS — Human Verification Guide (what a person must do)

Date: 2026-12-26 (updated 2027-01-01 after the SEAIT Student Handbook 2026 alignment — official
copy in `docs/reference/SEAIT-Student-Handbook-2026.pdf`). These are the remaining tasks that
**require a human** (an authenticator, a screen reader, institutional approval decisions, a
second host). Everything else is automated and green (`php artisan test --compact` — 462 tests / 7403 assertions; the local gate `scripts/ci.ps1` runs the same
checks plus build, audits, restore and browser smoke).

An interactive UAT run in dev `bakas` with synthetic data on 2026-12-30/31 exercised Task 1
(real Windows Hello passkey registration + action-bound step-ups), Task 2, Task 3 (the full
workflow), and Task 4 (public verify/revoke); results, evidence and findings are recorded in
`DECISION_REGISTER.md` #77 and `IMPLEMENTATION_STATUS.md`. Task 5 (manual
screen-reader/keyboard audit) completed 2027-01-01 — see `DECISION_REGISTER.md` #80.
**Remaining open here:** Task 6 SEAIT policy decisions, the formal SEAIT UAT
sign-off on the deployed HTTPS host, and optional Task 7 infrastructure items.

Work top to bottom; Task 6 is the human/institutional item still open.

## Before you start (5 minutes)

1. **Start the localhost server** (WebAuthn needs a *secure context* **and** a domain
   relying-party ID). Use **http://localhost:8000** — not `127.0.0.1:8000` (`127.0.0.1` is
   an IP literal; browsers reject the WebAuthn RP ID with `"This is an invalid domain."`).
   `config/passkeys.php` derives the RP ID and allowed origin from `APP_URL`, so point it
   at localhost temporarily:

   ```powershell
   cd C:\laragon\www\Bakas
   Copy-Item .env .env.before-human-test
   # edit .env: APP_URL=http://localhost:8000
   php artisan config:clear
   php artisan config:show passkeys.relying_party_id   # must print localhost
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Keep it running. Use **http://localhost:8000** for Tasks 1–4. (`http://bakas.test` still
   works for normal pages via Apache.) After testing, restore `.env` from
   `.env.before-human-test` and run `php artisan config:clear` — passkeys created under
   `localhost` are bound to that RP ID.

2. **Synthetic dev accounts** (dev database `bakas` only; already created, or re-create any
   time with the helper — it prints a temporary password to the console and never stores it
   in the repo):

   ```powershell
   php scripts\make-dev-accounts.php
   ```

   | Email | Role |
   |---|---|
   | `admin@bakas.test` | ADMINISTRATOR |
   | `registrar@bakas.test` | REGISTRAR |
   | `instructor@bakas.test` | INSTRUCTOR |
   | `student@bakas.test` | STUDENT (`SYN-2026-001`) |

   All are reset to `must_change_password = 1`, MFA cleared, no passkeys. Use the current
   temporary password from chat (or the script output if you re-run it) and choose your own
   password (15+ characters; common passwords are rejected) when prompted at first sign-in.
   Re-running the script resets everything.

   For Task 3 you also need Program Head and College Dean accounts: create
   `programhead@bakas.test` and `dean@bakas.test` via Admin **Users** (one person each —
   maker-checker compares `person_key`) and copy the one-time temporary passwords shown. If
   a temporary password is lost, use **Forgot password** (`/password/email`): locally
   `MAIL_MAILER=log` writes the reset link into `storage/logs/laravel.log` (no real email is
   sent) and the link is valid for 60 minutes. Whether newly provisioned
   (`must_change_password = 1`) accounts should be resettable this way is an `[OPEN]` SEAIT
   identity-policy question (gate 8; see `DECISION_REGISTER.md`).

3. Have ready: an **authenticator app** (Google Authenticator, Authy, Microsoft
   Authenticator, 1Password…) and a **phone with a camera/QR scanner** (or just copy the
   verification URL printed in the slip PDF).

---

## Task 1 — Real-authenticator WebAuthn passkey ceremony (top priority)

This closes the last open engineering item on FR-02/FR-13/FR-15: the browser ceremony code
(`public/js/passkey-ceremony.js`) is built and server-tested. **Verified in the dev synthetic
UAT run (2026-12-30/31):** real Windows Hello enrollment for Registrar and Administrator plus
action-bound step-ups (Admin MFA reset, Registrar apply-approved-change, Registrar revoke
slip) completed end-to-end; see `DECISION_REGISTER.md` #77. Re-run on the deployed HTTPS host
as part of formal SEAIT sign-off.

### Troubleshooting enrollment

- **"The authentication code is invalid."** — Be sure to enter the code shown *right now* (codes
  rotate every 30 s). Your device clock must be accurate/automatic (Ente Auth uses device time).
  If the page shows a *different* setup key than the one you added in Ente Auth, delete the old
  Ente entry and scan/copy the current key. (A step-math bug that rejected all standard codes
  was fixed on 2026-12-25; if you tested before that, retry now.)
- **"Your security setup session expired. Sign in again to continue."** — pending enrollment
  lasts 10 minutes. Sign in again, and on the enrollment page scan the QR/copy the key shown
  then (if the key differs from your Ente entry, replace the entry).
- **"Passkey registration did not complete: This is an invalid domain."** — You are on an
  IP-literal origin (`http://127.0.0.1:8000`) or `APP_URL` still points at `bakas.test`.
  WebAuthn requires a domain RP ID: use **http://localhost:8000** with
  `APP_URL=http://localhost:8000` and `php artisan config:clear` (see "Before you start").

### A. Register a passkey (Registrar)

1. Open **http://localhost:8000/login**.
2. Sign in as `registrar@bakas.test` with the temporary password.
3. First-login gate: set a new password → you are sent back to sign in → sign in again.
4. Staff TOTP enrollment: the page shows a **QR code** (in Ente Auth choose **+ → Scan QR**)
   and the manual setup key (optionally use **+ → Enter secret**; Copy key button provided) →
   enter the 6-digit code the app shows → confirm → save the recovery codes shown once →
   acknowledge.
5. Open **Account security** (`/profile/security`) → **Passkeys** → name it (e.g.
   "Windows Hello laptop") → **Add passkey**.
6. The browser/OS should prompt (Windows Hello PIN/fingerprint, or a security key). Complete
   it. Expected: the page reloads and the passkey is listed under "Registered passkeys".
7. If you get a message instead, **note the exact text** — especially if it says
   "Passkey ceremonies require a secure context…" (you are probably on `bakas.test`, not
   `localhost:8000`).

### B. Action-bound step-up verification (Administrator)

1. Open a second browser profile/incognito or sign out, then sign in as
   `admin@bakas.test` (same first-login: change password → re-login → TOTP enrollment).
2. **Enroll the admin's own passkey first:** open **Account security** (`/profile/security`) →
   **Passkeys** → name it (e.g. "Admin laptop") → **Add passkey** → complete Windows Hello.
   The passkey verifies the signed-in actor, so an admin step-up needs the admin's own
   registered passkey (Registrar and Administrator are the only roles with passkey enrollment).
3. Go to **Users** → open `instructor@bakas.test` → **Reset MFA** section → reason
   "WebAuthn human test" → click **Reset user MFA**.
   - Expected: the page returns with "Passkey verification is required…" and a guided
     **Passkey step-up verification** panel (step 2 of 3). This starts a pending,
     action-bound step-up for that user. **This is normal.**
4. In the **Passkey step-up verification** panel, click **Verify passkey** → complete
   Windows Hello / security-key prompt. Expected: BAKAS automatically resumes the protected
   action (no second click needed); status shows "Passkey verified. Completing the protected
   action…", the page redirects, and "User MFA was reset." appears.
5. Optional (Registrar surfaces): after you have data from Task 2, test **Revoke slip** at
   `/registrar/slips` (enter reason → click **Revoke** → the guided passkey panel appears →
   **Verify passkey**, and the revocation completes automatically) and **Apply approved
   change** from the sidebar **Approved corrections** queue
   (`/registrar/changes/approved-for-application`) the same way.

**Report back:** browser + OS, authenticator type (Windows Hello PIN/biometric or security
key), whether the OS prompt appeared for both *registration* and *assertion*, each status
message, and any error text. Audit evidence to attach: `PASSKEY_REGISTERED`,
`ADMIN_MFA_RESET`, `APPROVED_CHANGE_APPLIED` / `SLIP_REVOKED` success rows and the
`passkeys.last_used_at` stamp.

---

## Task 2 — TOTP with a real authenticator app + recovery code

Verified in the dev synthetic UAT run (2026-12-30/31): enrollment, password + TOTP login,
recovery-code acceptance, recovery-code reuse rejection, and TOTP replay rejection all
behaved as expected.

1. During Task 1's first-login TOTP enrollment, confirm your authenticator app generated a
   valid code and the app accepted it.
2. Sign out. Sign in again with password + the app's 6-digit code.
3. Sign out, sign in again, and instead use **one recovery code** (`Use recovery code`
   option). Expected: accepted once.
4. Try that same recovery code a second time. Expected: rejected.
5. Try re-using an already-used TOTP code within the same 30 seconds. Expected: rejected
   ("code already used" family of message).

**Report back:** did enrollment, TOTP login, recovery-code login, recovery-code reuse
rejection, and TOTP replay rejection all behave as expected?

---

## Task 3 — Full workflow UAT (synthetic data)

The checklist is in `docs/implementation/UAT_MATRIX.md` → "Human UAT checklist". Condensed
version on `http://localhost:8000` (use separate browser profiles/incognito per user; staff
need TOTP enrollment on first login). Verified end-to-end in the dev synthetic UAT run
(2026-12-30/31, `DECISION_REGISTER.md` #77):

1. **Registrar**: Departments → create (parent department is optional — leave blank for a
   top-level department); Terms → create; Subjects → create; Sections → create (deadline in
   the future, cutoff ≥ deadline, status OPEN, assign instructor + Program Head + College
   Dean); section roster → enroll `student@bakas.test`.
2. **Instructor**: My sections → Gradebook → Formulas → create formula using the structured
   editor (e.g. Quizzes 30 / Outputs 30 / Exams 40 — watch "Total weight: 100.00%") → save.
   Encode a draft score (e.g. 89) → check the computed grade (89.0 → 1.9).
3. Instructor: **Review and submit grade sheet** (`/instructor/sections/{section}/submit`)
   → check roster/completeness → attestation text + current TOTP from your app.
4. **Student**: My grades → see the grade; Concerns → open a concern for the section.
5. **Instructor**: open the concern → **In review** first (Save response), then **Resolved**
   with the staff response (Save response again). Ticket lifecycle is strictly Open → In
   review → Resolved/Closed; resolving must leave the grade unchanged.
6. **Instructor**: gradebook → "Request correction" on the locked entry → proposed score 95
   in all components (→ 95.0 / 1.4) + evidence reference text (or upload a PDF/PNG < 5 MB;
   with no local scanner configured an upload is stored but quarantined UNSCANNED and its
   download stays blocked) → reason text → submit.
7. **Program Head**: create `programhead@bakas.test` via Admin **Users** (role PROGRAM_HEAD)
   → first login (password change + TOTP enrollment) → Recommendations queue → open the
   request → decision RECOMMEND + reason + fresh TOTP → Record decision.
8. **College Dean**: create `dean@bakas.test` via Admin similarly (a distinct person) →
   Change approvals → APPROVE + TOTP → request becomes APPROVED (ledger `GRADE_CHANGE_APPROVED`).
9. **Registrar**: sidebar **Approved corrections** → apply (guided passkey step-up: click
   **Apply approved change** once, then **Verify passkey** in the panel and the action
   completes automatically; the Registrar pending notification links straight to this queue)
   → grade becomes 1.4 (ledger `GRADE_CHANGE_APPLIED`).
10. **Registrar**: Grade slips → use the searchable **Student** combobox (type a name or
    student number, pick from the dropdown) + the term → **Issue grade slip** (PDF downloads
    in the same tab) → check the QR code and "Verify online" URL. The QR/URL encodes `APP_URL`;
    on local dev that is `http://localhost:8000` (works on this PC), and once deployed with the
    public HTTPS `APP_URL` it resolves from any phone.
11. Public verify (Task 4).

**Report back:** which steps passed/failed; any confusing screen; exact error text if stuck.

---

## Task 4 — Phone QR scan + public verification + compare

Verified on the desktop in the dev synthetic UAT run (2026-12-30/31): Valid, Match
(`IT101 1.4`), No match (`IT101 1.9`), Invalid token, and optional Revoked after a
passkey-stepped-up slip revocation. Phone QR scanning still needs a reachable URL.

1. After issuing a slip (Task 3 step 10), open the downloaded PDF and check the QR code is
   visible.
2. **What the QR / "Verify online" line is for:** the verify page proves a presented slip is
   genuine and currently valid **without logging in and without revealing** names, student
   numbers, or grades. The QR encodes `APP_URL + /slips/verify/<token>` (a random 256-bit
   token; only its hash is stored) and the printed "Verify online:" line is the manual
   fallback when the QR cannot be scanned. The page shows only **Valid / Superseded /
   Revoked / Invalid**, cross-checked against the signed snapshot and the ledger.
3. **Scanning note:** locally `APP_URL=http://localhost:8000`, so the QR only opens on this
   PC. **Phone:** temporarily set `APP_URL=http://<your-PC-LAN-IP>:8000` in `.env`, serve
   with `php artisan serve --host=0.0.0.0 --port=8000` (the public verify page does not need
   HTTPS), issue a fresh slip, then scan with the phone camera. Revert `APP_URL` and run
   `php artisan config:clear` afterwards. In production the QR encodes the public HTTPS
   `APP_URL` and works from any phone.
4. **Compare box:** open the "Verify online:" URL → expect **Valid** (green), no personal
   data, and the "Printed slip contents" box. Type the slip's printed lines as
   `SUBJECT_CODE GRADE` — use the **Grade** column, not Normalized % (for the demo
   slip: `IT101 1.4`). Compare → **Match**. Change it to `IT101 1.9` → **No match**. The
   submission must be the complete printed set (no missing/extra/duplicate subject codes);
   the box returns only Match/No match and never reveals the stored snapshot.
5. Try a made-up URL token → expect **Invalid** (red).
6. Optional: have the Registrar revoke the slip (Grade slips → **Revoke slip** → passkey
   step-up) and reload the verify URL → expect **Revoked**.

**Report back:** did the QR scan resolve/open? Valid/Revoked/Invalid states, Match/No match.

---

## Task 5 — Screen-reader and keyboard audit (manual) — COMPLETE 2027-01-01

Completed 2027-01-01 (`DECISION_REGISTER.md` #80): human Tab-order/zoom/360px pass plus the
two follow-up fixes (combined searchable Student combobox on `/registrar/slips`; `Escape`
focus restoration to the visible trigger) re-checked by the tester on dev `localhost:8000`
("Yes, its done now"). The steps below are retained as the audit record.

Automated checks already pass (`agent-browser` axe-core 4.12.1: 0 violations/0 incomplete on
23 pages — login, public verify, eight role dashboards and key screens; run the extended
smoke via `scripts/browser-smoke.ps1` with content assertions). What's left is a human
screen-reader pass:

1. Start **NVDA** (free, nvaccess.org) or Windows Narrator (`Win + Ctrl + Enter`).
2. Visit and listen/operate: `/login`, instructor gradebook encoding, a Program Head/Dean
   approval queue + decision form, student portal grades/history, and the public verify page.
3. Keyboard only: Tab to every input/button/link; confirm a visible focus ring everywhere
   and no keyboard traps (including the Show/Hide password toggle on login, the passkey
   Verify button, and the sidebar nav).
4. Browser zoom to 200% and DevTools device emulation at 360px on a few data-heavy pages
   (gradebook, roster, ledger verify): nothing cut off or unreachable.
5. Optional: run the axe DevTools browser extension on the remaining screens not sampled
   (admin users, registrar structure pages, changes queues/show, concerns, slips).

**Report back:** screen reader/OS, list of issues with screen + element + what was announced
(or not), and severity.

---

## Task 6 — SEAIT policy decisions (needed before any real-data use)

**Updated 2027-01-01 after the SEAIT Student Handbook 2026 alignment** (`DECISION_REGISTER #82`):
the official handbook copy is in the repo at `docs/reference/SEAIT-Student-Handbook-2026.pdf`.
5 questions are now **answered by the handbook** (#4 §7.1.3 + §7.3; #5 §7.3.5; #6 §7.3.5(1)–(2);
#7 §7.3.5 Program Head title, delegation open; #10 §7.3.5), 2 are **partial** (#2 Table 7-2
authoritative, rounding assumption open; #3 DR/GWA/honors recorded, INC open), and 4 are
**reversible assumptions explicitly not SEAIT decisions** (#1, #8, #9, #11). The revised,
citation-backed brief is `docs/implementation/SEAIT_DECISION_BRIEF.md`. What still needs a
human/institutional answer:

1. **"Final approval" / step-up (gate 1, assumption — optional):** passkey step-up for
   Registrar apply/revoke + Admin MFA reset and fresh TOTP for PH/Dean/VPAA is recorded as a
   reversible security assumption (policy-toggleable); confirm or change.
2. **Rounding (gate 2, partial — open):** Table 7-2 bands are authoritative; confirm or
   replace the `ROUND_HALF_UP` to 1 decimal normalization before band lookup (e.g.
   99.349→99.3, 99.350→99.4; 74.95→75.0).
3. **INC (gate 3, partial — open):** DR §7.3.1, GWA §7.3.2, semestral honors §7.3.4, and Latin
   honors §10.4 are handbook-recorded (no GWA/honors logic built yet); the **INC definition
   and completion/conversion window are NOT in the handbook** — supply the rule or confirm
   BAKAS records no INC deadline and never auto-converts.
4. **Attendance (gate 4 — answered §7.1.3 + §7.3):** ≥20% absences = 5.0 (Dean may exempt);
   no attendance bonus/penalty. No attendance logic built.
5. **Correction cutoff (gate 5 — answered §7.3.5):** pre-deadline PH→Dean, post-deadline VPAA,
   never accepted 2 weeks after the submission deadline — the deadline+14-day cap is enforced
   in validation + `usp_SaveClassSection`.
6. **Downgrade (gate 6 — answered §7.3.5(1)–(2)):** passing grades cannot be downgraded or
   changed to failing (prohibited); stricter block on any numerically worse passing change
   kept, message handbook-cited; no re-exam to improve a passing grade.
7. **Program Head (gate 7 — answered title/role; delegation open):** `PROGRAM_HEAD` matches
   the handbook; scope/delegation rules remain open.
8. **Identity proof / `person_key` (gate 8, assumption — open):** Admin-verified accounts and
   maker-checker by role + `person_key` recorded as a reversible assumption; define a verified
   identity-linking procedure if one exists.
9. **Public slip disclosure (gate 9, assumption — Privacy Officer approval still required):**
   status-only verification (no names/student numbers/grades; unguessable 256-bit token;
   slip number not shown publicly), labeled pending approval and disabled for real records.
10. **SUBMITTED vs FINAL (gate 10 — answered §7.3.5):** once a final grade is entered it is
    final; single-step `SUBMITTED` aligns as the releasable state.
11. **Password reset for newly provisioned accounts (`DECISION_REGISTER #78`, assumption):**
    assumed posture is Admin reissue of a temporary password (must-change + audit) rather than
    email reset for never-activated accounts, because email-ownership proof needs verified
    institutional mailboxes. Current behavior is unchanged: `/password/email` works for any
    existing account (including `must_change_password = 1`) and clears the flag; no Admin
    reissue action exists yet. Local `MAIL_MAILER=log` is dev-only; production uses real SMTP.

**Report back:** decision per open/partial number (or "deferred"); we record them in the
decision register and adjust the behavior where a decision differs from the current default.

---

## Task 7 — Optional infrastructure items

- **Second-host restore:** on a *separate* SQL Server host, import the exported certificate
  + private key, then restore the `.bak` (procedure in `BACKUP_RESTORE_DRILL.md`). The
  same-server export→drop→re-import drill already passed.
- **CI runner:** `.github/workflows/ci.yml` runs on every push/PR to `main` (GitHub
  Actions `ubuntu-latest` with a SQL Server 2022 Linux service container, ODBC 18/sqlcmd,
  PHP 8.4 sqlsrv extensions, npm build, composer/npm audits, Pint, secret scanning,
  static analysis and the full suite with pcov coverage). The README badge reflects the
  latest run; recent runs are green — see the Actions tab for current status.
- **Load/scale test:** run concurrent-user and large-ledger benchmarks on the recorded
  deployment hardware (NFR-01/NFR-10 are unmeasured at production scale; a local 5,000-event
  verify took ~235 ms warm).

---

## When you're done

- Paste each task's results (pass/fail + exact messages). Everything you report gets recorded
  in `docs/implementation/` (decision register / visual verification / UAT matrix).
- If you want a clean slate before re-testing, re-run `php scripts\make-dev-accounts.php`.
- If a screenshot or screen recording helps, great — do not include real personal data;
  synthetic accounts only.
