# BAKAS — Human Verification Guide (what a person must do)

Date: 2026-12-26. These are the remaining tasks that **require a human** (an authenticator,
a screen reader, institutional approval decisions, a second host). Everything else is
automated and green (`php artisan test --compact` — 388 tests / 6438 assertions; the local
gate `scripts/ci.ps1` runs the same checks plus build, audits, restore and browser smoke).

Work top to bottom; Task 1 is the only item currently blocking a feature from being fully
verified end-to-end.

## Before you start (5 minutes)

1. **Start the localhost server** (WebAuthn needs a *secure context*; `http://bakas.test` is
   plain HTTP and browsers hide `navigator.credentials` there — verified 2026-12-25):

   ```powershell
   cd C:\laragon\www\Bakas
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Keep it running. Use **http://127.0.0.1:8000** for Tasks 1–3. (`http://bakas.test` still
   works for normal pages via Apache.)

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

3. Have ready: an **authenticator app** (Google Authenticator, Authy, Microsoft
   Authenticator, 1Password…) and a **phone with a camera/QR scanner** (or just copy the
   verification URL printed in the slip PDF).

---

## Task 1 — Real-authenticator WebAuthn passkey ceremony (top priority)

This closes the last open engineering item on FR-02/FR-13/FR-15: the browser ceremony code
(`public/js/passkey-ceremony.js`) is built and server-tested; no real authenticator has
completed it yet.

### Troubleshooting enrollment

- **"The authentication code is invalid."** — Be sure to enter the code shown *right now* (codes
  rotate every 30 s). Your device clock must be accurate/automatic (Ente Auth uses device time).
  If the page shows a *different* setup key than the one you added in Ente Auth, delete the old
  Ente entry and scan/copy the current key. (A step-math bug that rejected all standard codes
  was fixed on 2026-12-25; if you tested before that, retry now.)
- **"Your security setup session expired. Sign in again to continue."** — pending enrollment
  lasts 10 minutes. Sign in again, and on the enrollment page scan the QR/copy the key shown
  then (if the key differs from your Ente entry, replace the entry).

### A. Register a passkey (Registrar)

1. Open **http://127.0.0.1:8000/login**.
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
   `127.0.0.1:8000`).

### B. Action-bound step-up verification (Administrator)

1. Open a second browser profile/incognito or sign out, then sign in as
   `admin@bakas.test` (same first-login: change password → re-login → TOTP enrollment).
2. Go to **Users** → open `instructor@bakas.test` → **Reset MFA** section → reason
   "WebAuthn human test" → click **Reset user MFA**.
   - Expected: the page returns with "Passkey verification is required…" and a guided
     **Passkey step-up verification** panel (step 2 of 3). This starts a pending,
     action-bound step-up for that user. **This is normal.**
3. In the **Passkey step-up verification** panel, click **Verify passkey** → complete
   Windows Hello / security-key prompt. Expected: BAKAS automatically resumes the protected
   action (no second click needed); status shows "Passkey verified. Completing the protected
   action…", the page redirects, and "User MFA was reset." appears.
4. Optional (Registrar surfaces): after you have data from Task 2, test **Revoke slip** at
   `/registrar/slips` (enter reason → click **Revoke** → the guided passkey panel appears →
   **Verify passkey**, and the revocation completes automatically) and **Apply approved
   change** at `/registrar/changes/approved-for-application` the same way.

**Report back:** browser + OS, authenticator type (Windows Hello PIN/biometric or security
key), whether the OS prompt appeared for both *registration* and *assertion*, each status
message, and any error text.

---

## Task 2 — TOTP with a real authenticator app + recovery code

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
version on `127.0.0.1:8000` (use separate browser profiles/incognito per user; staff need
TOTP enrollment on first login):

1. **Registrar**: Departments → create; Terms → create; Subjects → create; Sections →
   create (deadline in the future, cutoff ≥ deadline); section roster → enroll
   `student@bakas.test`.
2. **Instructor**: My sections → Gradebook → Formulas → create formula using the structured
   editor (e.g. Quizzes 30 / Outputs 30 / Exams 40 — watch "Total weight: 100.00%") → save.
   Encode a draft score (e.g. 89) → check the computed grade (89.0 → 1.9).
3. Instructor: **Review and submit grade sheet** (`/instructor/sections/{section}/submit`)
   → check roster/completeness → attestation text + current TOTP from your app.
4. **Student**: My grades → see the grade; Concerns → open a concern for the section.
5. **Instructor**: open the concern → resolve it (grade must stay unchanged).
6. **Instructor**: gradebook → "Request correction" on the locked entry → proposed score 95
   → optional evidence file (PDF/PNG, <5 MB) → submit.
7. **Program Head** — no such dev account exists yet; create one via Admin **Users** (role
   PROGRAM_HEAD), sign in + enroll TOTP → Recommendations queue → RECOMMEND with TOTP.
8. **College Dean** — create via Admin similarly → Change approvals → APPROVE with TOTP.
9. **Registrar**: Approved corrections → apply (guided passkey step-up: click apply once,
   then **Verify passkey** in the panel and the action completes automatically) → grade
   becomes 1.4.
10. **Registrar**: Grade slips → Issue a grade slip for `student@bakas.test` + the term →
    PDF downloads → check the QR code and "Verify online" URL.
11. Public verify (Task 4).

**Report back:** which steps passed/failed; any confusing screen; exact error text if stuck.

---

## Task 4 — Phone QR scan + public verification + compare

1. After issuing a slip (Task 3 step 10), open the downloaded PDF and check the QR code is
   visible.
2. **Scanning note:** the slip QR encodes the app URL (`APP_URL` + `/slips/verify/<token>`,
   currently `http://bakas.test/...`). A phone on your Wi‑Fi cannot resolve `bakas.test`
   unless it has the same hosts entry. Two easy ways to test:
   - **Desktop:** copy the "Verify online:" URL printed in the PDF into the browser — the
     page should show **Valid** (green), no names/numbers/grades, and a compare box.
   - **Phone:** temporarily set `APP_URL=http://<your-PC-LAN-IP>:8000` in `.env`, serve with
     `php artisan serve --host=0.0.0.0 --port=8000` (the public verify page does not need
     HTTPS), issue a fresh slip, then scan with the phone camera. (Remember to revert
     `APP_URL` afterwards / run `php artisan config:clear` if you cached config.)
3. On the verify page, paste lines like `IT101 1.4` (use your subject code and grade as
   printed in the slip) into "Printed slip contents" → **Compare** → expect **Match**; change
   the grade → expect **No match**.
4. Try a made-up URL token → expect **Invalid** (red).
5. Optional: have the Registrar revoke the slip (Task 1 step 5) and reload the verify URL →
   expect **Revoked**.

**Report back:** did the QR scan resolve/open? Valid/Revoked/Invalid states, Match/No match.

---

## Task 5 — Screen-reader and keyboard audit (manual)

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

These are recorded `[OPEN]` in `docs/implementation/DECISION_REGISTER.md`; BAKAS uses
conservative defaults until SEAIT answers. Each needs a decision owner + written answer:

1. **"Final approval" / step-up (gate 1):** is Registrar passkey step-up (apply correction,
   revoke slip) + Admin MFA reset acceptable as the high-assurance action, with Program
   Head/Dean/VPAA using fresh TOTP? Or should academic approvers also hold passkeys?
2. **Rounding (gate 2):** confirm `ROUND_HALF_UP` to 1 decimal for normalized % (e.g.
   99.349→99.3, 99.350→99.4; 74.95→75.0) — or supply the official rule.
3. **INC / DR / GWA / honors (gate 3 + 10.5):** provide the written INC completion
   period/conversion rule (BAKAS currently records no INC deadline and never auto-converts),
   DR reversal rules, GWA computation, and honors/honor-roll thresholds.
4. **Attendance conflict (gate 4):** confirm BAKAS will build no attendance penalty/bonus.
5. **Correction cutoff (gate 5):** confirm the two-week cutoff rejects **new** requests
   at/after the deadline while timely accepted requests stay actionable (no auto-expiry).
6. **Downgrade rule (gate 6):** confirm whether numerically worse changes of a passing grade
   should stay blocked, or define allowed cases.
7. **Program Head mapping (gate 7):** confirm `PROGRAM_HEAD` naming/scope (handbook) replaces
   "Department Head", and delegation rules.
8. **Identity proof / `person_key` (gate 8):** define how a person's identity is verified
   when linking accounts for maker-checker independence.
9. **Public slip disclosure (gate 9):** Privacy Officer approval for validity-only public
   verification (no names/student numbers/grades).
10. **SUBMITTED vs FINAL (gate 10):** is a distinct release/finalization step required after
    submission, or is `SUBMITTED` the releasable state?

**Report back:** decision per number (or "deferred"); we record them in the decision register
and adjust the behavior where a decision differs from the current default.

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
