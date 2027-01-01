# BAKAS — Browser / Visual Verification Record (Stage 9–10 addendum)

> **Historical snapshot.** Entries below record verification as of 2026-12-25 (Stage 9–10
> and the auth/landing pass); counts cited there are from those dates. The latest Sprint D
> 0b pass is in Addendum 6 below and `C:\laragon\tmp\bakas-sprint-d-evidence\ui\`.
> Current test counts and status: `IMPLEMENTATION_STATUS.md`.

Date: 2026-12-25. Tools: Paseo browser host `DESKTOP-IIUKRIB` (Chromium webview) for DOM,
snapshot, keyboard and viewport checks; DeskDive desktop automation for a real-desktop observe;
PyMuPDF + zxing-cpp for PDF rendering/QR decoding (throwaway tooling under `C:\laragon\tmp`,
not part of the repo).

## Browser rendering (real Chromium engine, `http://bakas.test`)

| Check | Method | Result |
|---|---|---|
| `/login` renders with accessible name | Paseo snapshot | Title `Sign in · BAKAS`; heading `Sign in to BAKAS`; Email/Password textboxes and Sign in button exposed with labels (25 nodes, 3 refs) |
| Lang + viewport | `document.documentElement.lang`, viewport meta | `lang=en`, `width=device-width, initial-scale=1` |
| Keyboard tab order on `/login` | Real Tab keypress + DOM order query | Email → Password → Sign in; every control labelled |
| 360px layout, `/login` | Resize viewport to 360×740; measure `scrollWidth` vs `innerWidth` | `scrollWidth=360`, **no horizontal overflow** |
| 360px layout, `/slips/verify/<unknown>` | Same | Heading `Grade slip verification`, `Invalid`, lang/viewport present, **no horizontal overflow** |
| Public verify snapshot (360px) | Paseo snapshot | 13 nodes; status `Invalid`; disclosure note present |

**Screenshot limitation (recorded honestly):** Paseo tab screenshots repeatedly returned
"The tab has not painted yet" (background webview never paints in this host), and the DeskDive
desktop click required local confirmation; the DeskDive session was then paused locally and was
stopped cleanly (`session_stop`, state `terminated`). A DeskDive desktop observe was captured
successfully before the pause (Paseo UI with the `bakas.test` tab visible). Visual layout
confirmation therefore rests on the rendered-PDF image inspection below plus DOM/viewport
measurements, not on browser screenshots.

## Secure-context finding (WebAuthn)

Evaluated in the real browser on `http://bakas.test`:

```json
{"secureContext": false, "hasCredentials": false}
```

Plain-HTTP `bakas.test` is **not** a secure context, so `navigator.credentials` is unavailable
there. WebAuthn ceremonies require HTTPS (trusted certificate) or `http://localhost`. This is
now surfaced in the UI by `public/js/passkey-ceremony.js` (`supportError()`), verified live:
loading the script and calling `BakasPasskeys.supportError()` returned the secure-context
message naming the origin. Base64url helpers were verified in-browser:
`Hello-World` round-trip (`SGVsbG8tV29ybGQ`), challenge bytes `[72,101,108,108,111]`,
allow-credential id bytes `[1,2,3]` — all correct.

## PDF / QR visual verification — bug found and fixed

Generated a synthetic slip PDF via `SlipService::renderPdf()` (verify URL
`http://bakas.test/slips/verify/0123…cdef`, 64-hex token), rendered page 1 at 200 DPI with
PyMuPDF and inspected the image:

- **Before fix:** layout, grades table (incl. INC row with `—`), footer all correct, but the
  **QR code was missing** between the verify URL and the footer. Root cause: Dompdf's SVG
  adapter does not render BaconQrCode's inline SVG (path with `fill-rule="evenodd"`/transform
  groups). Previous tests asserted only the `%PDF` header, so this shipped silently.
- **Fix:** `SlipService::renderPdf()` now rasterizes the QR matrix to PNG with GD
  (`renderQrPng()`: Bacon `Encoder`, EC level M, 10 px/module, 4-module quiet zone) and embeds
  it as an `<img>` data URI (180×180 CSS px). SVG fallback retained if GD is unavailable.
- **After fix:** QR visible and crisp on the rendered page; `zxing-cpp` decoded exactly one
  QR code from the 200-DPI render with text **byte-identical** to the expected verify URL
  (`match: True`).
- **Regression guard:** `tests/Feature/Stage10/SlipPdfQrTest.php` (2 tests) asserts the PDF
  embeds an image XObject (`/Subtype /Image`) when a verify URL is given and embeds none when
  it is not.

## Local responsiveness probe (indicative only, not a load test)

5 sequential `curl` requests each via Apache on this machine (cold first sample included):

| URL | avg | samples (ms) |
|---|---|---|
| `/health` | 562 ms | 1172, 478, 378, 389, 394 |
| `/login` | 432 ms | 539, 402, 423, 400, 396 |
| `/slips/verify/<unknown>` | 476 ms | 563, 487, 423, 469, 439 |

Steady-state ≈ 390–490 ms per request locally. **No concurrency/load claim** — NFR-01/NFR-10
remain unmeasured at scale.

## WebAuthn browser ceremony JS (implemented this pass)

- `public/js/passkey-ceremony.js`: base64url↔ArrayBuffer conversion, creation/request option
  normalization (challenge, user.id, credential ids), `navigator.credentials.create/get`,
  JSON confirm endpoints, CSRF header, secure-context/feature guards with `role=status`
  messaging, `window.BakasPasskeys` test surface.
- Wired into: profile passkey registration form (`data-passkey-register`), and a shared
  `partials/passkey-stepup.blade.php` partial (one-use, action-bound verify button) included on
  Registrar approved-corrections, Registrar slips, and Admin user (MFA reset) pages.
  `@stack('scripts')` added to `layouts/app`.
- Tests: `tests/Feature/Stage10/PasskeyCeremonyUiTest.php` (5 tests / 25 assertions);
  existing passkey endpoint suites still pass (`Stage3CompletionTest` 17/17).
- **Not yet executed:** a ceremony against a real authenticator. That requires serving the app
  over HTTPS (or localhost) with a WebAuthn-capable authenticator — recorded open in
  `DECISION_REGISTER.md` item 51.

## Suite state after this pass

`php artisan test --compact` → **132 passed, 970 assertions**; Pint passed; `composer audit`
clean; `bakas_test` restored (18 tables / 27 procedures, 26 EXECUTE grants).

## Addendum (2026-12-25, second visual/browser + load pass)

- **Headless Chrome screenshots (real desktop Chrome 159 binary):** `/login` at 1280×900 and
  500×800 rendered correctly (card centred, labelled inputs, visible focus outline, full-width
  Sign-in button) and were visually inspected. At `--window-size=360` the headless screenshot
  clipped the right edge — diagnosed as Chrome headless's minimum window width (~500px)
  cropping a correctly laid-out page, **not** a layout bug: the CSS is fluid
  (`body{padding:1.5rem}`, card `max-width:420px`, inputs `100%`) and the earlier Paseo
  360px DOM measurement reported `scrollWidth == innerWidth == 360` (no overflow) on both
  `/login` and the public verify page. Defensive CSS added anyway: `section.panel` now has
  `overflow-x:auto` so wide tables scroll inside their panel on narrow screens.
- **Secure-context proof (localhost):** served via `php artisan serve --host=127.0.0.1
  --port=8000`, loaded in Chromium: `secureContext=true`, `navigator.credentials.create/get`
  are functions, and `BakasPasskeys.supportError()` returns `null`. The ceremony JS is ready;
  only a real authenticator + user gesture remain (no PIN was entered by the agent).
- **Axe-core accessibility runs (axe-core 4.10.2 via CDN, injected in Chromium):**
  **0 violations** on all six pages checked — `/login` (localhost), public
  `/slips/verify/<unknown>`, `/password/email`, and authenticated
  `/student/deadlines`, `/profile/security`, `/student/grades` (logged in as a synthetic
  student created for the probe in the dev DB, then deleted with its probe audit rows;
  `remaining_count=0` verified). Authenticated axe coverage is therefore the shared
  `layouts/app` chrome + those three views, not every screen.
- **Concurrent HTTP probe (10 workers, Python urllib, Apache/mod_php on this dev machine):**

  | URL | n | ok | notes |
  |---|---|---|---|
  | `/health` | 100 | 84 | avg 1629ms, p95 2576ms (1st probe); 30-req recheck: 28×200 + 2×500 |
  | `/login` | 100 | 88 | avg 1442ms, p95 1682ms; recheck: 26×200 + 4×500 |
  | `/slips/verify/<unknown>` | 100 | 30 | remainder mostly **429 by design** (`throttle:30,1`); recheck within window: 28×429 + 2×500 |

  The intermittent 500s are all one error (45 occurrences, 10:22–10:23 only):
  `MissingAppKeyException` ("No application encryption key has been specified") despite a
  correct `APP_KEY` (length 51) in `.env` and no config cache. Sequential requests are
  unaffected (20/20 × 200 after the probe). Working hypothesis: Windows/Apache concurrent
  `.env` reads transiently return empty under thread contention. This is a **dev-environment
  (Laragon/Windows) finding to investigate before production** (e.g. `config:cache` in
  deployment, or a non-Windows stack); it is not reproduced sequentially. NFR-01
  (≤2s @10 concurrent) is therefore **not claimed** on this evidence.
- **Ledger verification timing (synthetic chained events in `bakas_test`):** generated 1,000
  valid HMAC-chained `GRADE_SUBMITTED` events (head updated, `valid=true`) — `verifyChain()`
  took 108.5 / 95.7 / 91.1 ms over 3 runs. At 5,000 events: 500.7 (cold) / 243.2 / 229.0 ms
  warm. Warm marginal cost ≈45µs/event; linear projection for 100k events ≈5s, inside the
  30s NFR-01 target — but this is a **projection**: the verifier loads all rows via `->get()`,
  so 100k was not executed and memory behaviour at that size is unverified. Synthetic rows
  were purged afterwards (`migrate:fresh` + provisioning 02 + gate 03; ledger=0, users=0).
- **Malware scanning:** Windows Defender `MpCmdRun` proven (clean exit 0; EICAR test file
  detected, exit 2). Operator procedure in `MALWARE_SCANNING.md`; in-app wiring remains open.
- **Suite after this addendum:** `php artisan test --compact` → **136 passed, 1001 assertions**
  (adds `DeadlineTrackerTest` 4/31); Pint passed.

## Addendum 3 (2026-12-25): scanner wiring, MissingAppKey experiment, browser-smoke script

- **Evidence malware scanning wired in-app** (`EvidenceScanner`, `BAKAS_EVIDENCE_SCAN_COMMAND`):
  scans the uploaded temp file before any row/stored file; exit 0 clean / 2 infected / other
  unavailable → fail-closed rejection + `EVIDENCE_SCAN_REJECTED` audit. Live Defender proof
  through the service initially returned a **false clean** for EICAR: MpCmdRun *skips*
  forward-slash paths, prints "was skipped", exits 0. Fixed by Windows path normalization +
  treating exit-0-with-"was skipped" as unavailable; re-proof: clean=`clean`, EICAR=`infected`.
  Tests: `EvidenceScanWiringTest` 5/16 assertions. Details: `MALWARE_SCANNING.md`.
- **MissingAppKey concurrency experiment (conclusive):** baseline 10-way probe reproduced
  5×HTTP 500 / 60 requests (log `MissingAppKeyException` +4). After `php artisan config:cache`:
  60/60 OK, **zero** new log errors. Cache then cleared (`config:clear`, `/login` 200 after).
  Larger cached probe (10 workers × 100): `/health` 100/100 (avg 1503ms, p95 1897ms),
  `/login` 100/100 (avg 1376ms, p95 1640ms) on this dev machine. Production rule added to
  `SETUP_GUIDE.md` §7: always `config:cache` in deployed environments (re-cache after env
  changes). Root cause at the PHP/Windows level (concurrent `.env` reads) remains a hypothesis;
  the mitigation is proven empirically.
- **Browser-smoke script:** `scripts/browser-smoke.ps1` (headless Chrome screenshots of
  `/login` 1280/500 + public verify, `/health` check, exit-code contract, no new dependencies).
  Ran locally: all checks PASS, exit 0 (screenshot bytes 12632 / 9968 / 13068, identical to the
  manual captures). Usable in CI on any Chrome-equipped runner.
- **Suite after addendum 3:** `php artisan test --compact` → **141 passed, 1017 assertions**;
  Pint passed; `bakas_test` restored (18 tables / 27 procedures, 26 grants).

## Addendum 4 (2026-12-25 solo pass)

- GRADE_CHANGE_APPROVED ledger event now emitted on final Dean/VPAA approval (same transaction
  in `usp_RecordGradeChangeDecision`, ownership chain); tests assert SUBMITTED → APPROVED →
  APPLIED.
- Slip issue UI form (`POST /registrar/slips`) and structured formula editor (component rows,
  weight-total guard in integer hundredths, JSON preview, noscript fallback) shipped; editor JS
  verified in Chromium (`BakasFormula.buildDefinition` skips blank rows; 30/30/40 → 10000;
  33.33/33.33/33.34 → 10000).
- Certificate-portability restore drill executed (see `BACKUP_RESTORE_DRILL.md`): backup →
  export cert+key → drop cert → verify fails → re-import → verify valid → disposable restore
  (18/27, head 0) → cleanup.
- `scripts/ci.ps1` executed exit 0: Pint --test, full suite **143 passed, 1043 assertions**,
  composer audit, bakas_test restore, browser smoke. `bakas_test` restored (18/27, 26 grants).

## Addendum 6 (2026-12-25) — CRITICAL TOTP step bug fixed + enrollment QR/banners

- **Bug (found from real human TOTP enrollment with Ente Auth):** `TotpService::verifyAndGetStep()`
  computed `intdiv($google2fa->getTimestamp(), 30)`, but Google2FA's `getTimestamp()` already
  returns the 30-second time slice `(int)(time()/keyRegeneration)`. The app therefore verified
  codes for 15-minute slices — every standard authenticator code (Ente/Google/Microsoft) was
  rejected as invalid. Automated tests had replicated the same wrong step formula. Fix:
  `$currentStep = (int) $this->google2fa->getTimestamp()`. New `Unit/TotpCompatibilityTest`
  (4 tests / 11 assertions) checks verification against an independent RFC 6238 implementation
  (current step, previous step in window, steps ±5 rejected, otpauth URI parameters). All
  test helpers updated to the correct step formula.
- Real-browser verification: independent RFC 6238 code for the reported secret verified by
  `TotpService` (code 948392 → step 59940421).
- Enrollment UX: `FirstFactorEnrollmentController` now also passes a server-rendered QR PNG
  (new shared `App\Support\Qr\QrPng`, GD, also used by `SlipService`); enrollment view shows
  QR + manual setup key + Copy key button + explicit otpauth parameters
  (`algorithm=SHA1&digits=6&period=30`); Student profile TOTP enrollment shows the same QR.
- Flash banners: `layouts/auth.blade.php` now renders `session('status')` and `$errors` globally
  for every auth screen (duplicates removed from individual views); new success flashes:
  password verified (→ new password / → enrolment / → 2FA challenge), TOTP enrollment confirmed
  (acknowledge screen status line), recovery acknowledged ("Two-factor authentication is active.
  Welcome to BAKAS."), student password-only sign-in ("Signed in successfully."), expired
  pending session messages ("Your security setup session expired. Sign in again to continue.").
- Tests: `Stage10/EnrollmentUxTest` 4 tests / 37 assertions (QR + copy + status banner; standard
  RFC code confirms enrollment + success banners; invalid code shows alert and keeps pending;
  expired pending redirects to login with clear status). Suite: **154 passed, 1116 assertions**.
- `scripts/ci.ps1` fixed: an `exit` inside the restore step was terminating the script before
  the browser-smoke step; all 5 steps now run and report (Pint test, PHPUnit, composer audit,
  bakas_test restore, browser smoke). Re-run: All CI steps passed.

## Addendum 5 (2026-12-25) — Auth + landing designs

- `/` no longer serves Laravel's default welcome page: `welcome.blade.php` is now a BAKAS
  landing page (forest header + Sign in/Open dashboard chip, eyebrow chip, hero headline
  "Grades you can verify. Changes you can trace.", lede + CTA, three feature cards, privacy
  callout, prototype footer). Verified in headless Chrome at 1280 and 500, axe-core 0
  violations, 360px no page overflow (scrollWidth 345 ≤ 360).
- `layouts/auth.blade.php` redesigned as the branded split screen: left Deep Forest Green
  identity panel (shield-check mark, BAKAS wordmark, promise line, three principles,
  prototype foot; ≤560px / 44%) + centered white form card on the right; collapses to a
  compact green header below 900px. All auth screens (login, forgot/reset, 2FA, first-login,
  first-factor enrollment) inherit it.
- `auth/login.blade.php`: email field, password field with Show/Hide toggle
  (`data-password-toggle`, `aria-pressed` false↔true, label Show/Hide password, focus returns
  to field — exercised live in Chromium: type password→text→password, attributes and text
  all flipped correctly), Sign in button, Forgot-password link, staff security guidance.
  Axe-core 0 violations on `/login` and `/`. 360px no overflow (scrollWidth 360).
- Tests: `tests/Feature/Stage10/AuthDesignTest.php` 3 tests / 25 assertions (landing
  branded + CTA links; login identity mark, toggle attrs, recovery link, help text; other
  auth pages share the shell).
- Screenshots refreshed: `docs/assets/login.png`, `docs/assets/landing.png`,
  `docs/assets/login-mobile.png` (all visually inspected). `scripts/ci.ps1` re-run exit 0:
  **146 tests / 1068 assertions**, Pint test-mode passed, composer audit clean, bakas_test
  restored, browser smoke passed.

## Addendum 6 (2026-12-26) — Sprint D 0b UI evidence pass

- Ran against a temporary local `php artisan serve` (`127.0.0.1:8123`) pointed at
  `bakas_test` with synthetic demo data; dev `bakas` untouched; server stopped and
  `bakas_test` restored clean afterwards.
- `scripts/browser-smoke.ps1` extended with rendered-DOM content assertions on landing,
  login/auth and public slip verification, plus optional `agent-browser` authenticated flow
  (password + TOTP → dashboard content → queue content). Run result: exit 0, all 18 checks
  passed (`C:\laragon\tmp\bakas-sprint-d-evidence\0b-browser-smoke.txt`).
- Screenshots (evidence only, not in repo; `C:\laragon\tmp\bakas-sprint-d-evidence\ui\`):
  smoke captures (login 1280/500, public verify, authenticated dashboard/queue), all eight
  role dashboards, and key screens (admin users, registrar slips/approved changes,
  instructor gradebook/attestation review, Program Head queue showing the
  **Unassigned approver** row, change review, Dean/VPAA queues, auditor security events and
  ledger verify, student slips/grades) — 21 PNGs total.
- Automated accessibility: `agent-browser 0.45.1` (embedded axe-core 4.12.1) audited 23
  pages (login, public verify, 8 role dashboards, 13 key screens): **0 violations, 0
  incomplete** on every page (`0b-a11y-summary.txt`, per-page `a11y-*.json`).
- Not run / not claimed: manual screen-reader pass, WCAG 2.2 AA certification, real
  authenticator/passkey ceremony (P0-02), native phone QR scan.

## Addendum 7 (2026-12-26) — UI/UX upgrade Batch U-1 (tokens v2 foundation)

- Branch `design/ui-ux-upgrade` from `e6f9f29` (checkpoint `checkpoint/pre-ui-ux-upgrade`
  at `e6f9f29`); local only, no merge/push at batch gate.
- Evidence directory: `C:\laragon\tmp\bakas-ui-redesign-evidence\` (`before/`, `after/`,
  `all-after/`, logs). Ran against a temporary local `php artisan serve` on
  `127.0.0.1:8124` with synthetic demo data in `bakas_test` (dev `bakas` untouched);
  server stopped after capture and `bakas_test` restored for the gate.
- Before/after screenshots (1280×900 unless noted, plus login at 390×844): login,
  instructor dashboard, admin users table page; same pages captured before (Arial/system
  stack, flat components) and after (self-hosted Inter + Inter Tight, tokens v2 shadows/
  radii/spacing, icon component, restyled inputs/buttons/badges/tables/pagination).
- Accessibility: `agent-browser 0.45.1` embedded axe-core 4.12.1 audited 24 pages after
  the change (login, landing, public verify, all 8 role dashboards, and 13 key screens
  including the Program Head queue, change review, registrar slips/approved, instructor
  gradebook/attestation, admin users, auditor ledger/security-events, student
  grades/slips): **0 violations, 0 incomplete** on every page (per-page `a11y-*.json` and
  `capture-log.txt` in `all-after/`). Also verified 0 violations at 390px login.
- Fonts self-hosted via Vite (`resources/fonts/*.woff2`, OFL license files) and Lucide
  icons embedded through `App\Support\Ui\IconCatalog` / `<x-icon>` (ISC license file);
  no external CDN/network URLs in the stylesheet.
- Not in U-1: shell/dashboard rebuild (U-2), work-screen interactions such as gradebook
  grid/command palette/mobile drawer/tables density/sort (U-3). Manual screen-reader
  audit remains outstanding.

## Addendum 8 (2026-12-26) — UI/UX upgrade Batch U-2 (Shell + Dashboards)

- Branch `design/ui-ux-upgrade` from `a87df12` (U-1); local only, no merge/push at batch
  gate; dev `bakas` untouched.
- Evidence directory: `C:\laragon\tmp\bakas-ui-redesign-evidence\` (`u2-before/`,
  `u2-after/`, `u2/after/`, `u2/all-after/`, `u2-interactions/`, logs). Temporary local
  `php artisan serve` on `127.0.0.1:8125` with synthetic demo data in `bakas_test`;
  server stopped and `bakas_test` restored for the gate.
- Before/after screenshots per role dashboard at 1280×900 and 390×844: eight roles
  (admin, registrar, instructor, program head, college dean, VPAA, auditor, student) in
  `u2-before/dashboard-{role}-{1280,390}.png` and
  `u2-after/dashboard-{role}-{1280,390}.png`. Before = U-1 tokens/components with old
  shell/panels; after = grouped collapsible sidebar + user card + topbar/breadcrumbs/global
  search/palette trigger + rebuilt dashboards (stat cards with icons/context, primary
  action, recent activity, empty states).
- Accessibility: `agent-browser 0.45.1` embedded axe-core 4.12.1: **45 audit JSON files,
  all 0 violations / 0 incomplete** — 24 desktop pages (`u2/all-after`), all 8 dashboards
  at 1280 and 390 (`u2-after`, 16 files), login 1280/390 + instructor dashboard + admin
  users (`u2/after`), and search results (`u2-interactions`).
- Keyboard-only verification (`u2-interactions/interactions-log.txt`): Tab lands on skip
  link with visible 2px outline, Enter moves focus to `#main-content`; collapse toggle
  via Enter sets `sidebar-collapsed`/`aria-expanded="false"` and persists in localStorage
  then restores; Ctrl+K opens palette focused on its input, ArrowDown sets active item,
  typing filters to "My slips", Enter navigates to `/student/slips`, Escape closes and
  restores focus to the palette trigger; at 390px Tab reaches the menu button, Enter opens
  the drawer with focus inside the sidebar, 12 Tabs stay trapped inside, Escape closes
  and restores focus to the menu button. Search UI screenshot (`search-results-1280.png`)
  shows Registrar results for `IT101` (section + subject, no grade values).
- Not in U-2: work-screen interactions (gradebook grid/autosave, queue/review, list
  sort/filter/density/page-size/mobile cards, auth/step-up modals, landing/verify polish,
  toasts/live regions, gradebook autosave tests) are Batch U-3. Manual screen-reader audit
  remains outstanding; no notification bell was added because notifications do not exist.

## Addendum 9 (2026-12-26) — UI/UX upgrade Batch U-3 (Work Screens)

- Branch `design/ui-ux-upgrade` from U-2 `d59b58c`; local only, no merge/push at batch
  gate; dev `bakas` untouched. Presentation/interaction only; no new routes, schema,
  procedure, auth/scope/masking/audit behavior changes.
- Evidence directory: `C:\laragon\tmp\bakas-ui-redesign-evidence\` (`u3-before/`,
  `u3-after/`, `u3/all-after/`, `u3-interactions/`, logs). Temporary local server on
  `127.0.0.1:8126` with synthetic demo data in `bakas_test`; stopped and `bakas_test`
  restored for the gate.
- Before/after screenshots at 1280×900 and 390×844 for 14 work screens in
  `u3-before/*-{1280,390}.png` and `u3-after/*-{1280,390}.png`: landing, public verify,
  password reset, TOTP enrollment, instructor gradebook (editable section), instructor
  attestation review, registrar slips, registrar departments, registrar approved
  corrections, admin users, Program Head queue, change request review, student grades,
  student slips. Before = U-2 state (stashed WIP, rebuilt U-2 assets); after = U-3.
- Accessibility: `agent-browser 0.45.1` embedded axe-core 4.12.1: **52 audit JSON files all
  0 violations / 0 incomplete** — 24 desktop pages in `u3/all-after`, 28 work-screen audits
  (14 × 1280/390) in `u3-after`.
- Interaction verification (`u3-interactions/interactions-log.txt`, screenshots in
  `u3-interactions/`): gradebook live edit 80→90 updated preview 80.0→90.0 and subtotal
  90.00 pts; autosave indicator moved `Autosave ready…` → `Saving…` → `Saved HH:MM` using
  the existing PUT draft endpoint (no new route); registrar slips table tools present
  (filter/density/sort/page-size/count, 7 `data-label` cells), passkey sheet shows 3
  steps; confirmation modal opened for Revoke with message and record "Grade slip #1 for
  Demo Student (2026-2027-1S v1)" (`role="alertdialog"`), Cancel hid it; password strength
  meter went Weak (15-char requirement) → Strong on a 26-char passphrase; search results
  axe 0/0 from U-2 tooling. Gradebook keyboard/autosave and sheet markup covered by
  `WorkScreensUxTest` 7 tests (tests-first evidence `u3-work-tests-first.txt`: 6 failed /
  1 fixture error before implementation).
- Not in U-3: WebAuthn ceremony remains human-blocked (P0-02); manual screen-reader audit;
  load testing; `[OPEN]` policy gates untouched. Merge-readiness for `design/ui-ux-upgrade`
  (U-1+U-2+U-3) is reported separately; no merge/push performed.

## Addendum 10 (2026-12-26) — E-Series Batch E-1 (Formula & Submission Integrity)

- Branch `e-series` from `checkpoint/pre-e-series` at `f886e92`; local only, no merge/push;
  dev `bakas` untouched. Presentation/functional integrity changes only; no routes, no
  tables/columns added (18 tables / 27 procedures / 25 migrations applied in bakas_test).
- Evidence directory: `C:\laragon\tmp\bakas-e-series-evidence\`. Before/after screenshots
  at 1280×900 and 390×844 for changed pages in `e1-before/` and `e1-after/`: formula editor
  (`/instructor/sections/2/formulas`, now locked after draft reference), submitted/locked
  gradebook (`/instructor/sections/1/gradebook` with `data-section-locked` banner), draft
  gradebook (`/instructor/sections/2/gradebook`). Before = merged main `f886e92`; after =
  E-1.
- Accessibility: `agent-browser 0.45.1` embedded axe-core 4.12.1 audited the three changed
  pages at 1280 and 390 (**6 audit JSON files, all 0 violations / 0 incomplete**).
- Interaction verification (`e1-interactions/interactions-log.txt`,
  `formula-editor-1280.png`, `gradebook-locked-1280.png`): formula editor initial total
  100.00% (ready), passing threshold + component type visible, read-only JSON preview
  contains WEIGHTED_COMPONENTS; changing a weight to 20.00 updates total to 90.00%, sets
  `data-valid=false` and weight `aria-invalid=true`, blocks submit (stayed on page);
  restoring 30.00% + renaming label updates preview and hidden definition_json; add/remove
  component yields 4→3 rows with unique IDs; locked gradebook shows banner, no autosave
  indicator and no draft forms.
- Tests: `FormulaEditorE1Test`, `FormulaActivationE1Test`, `FormulaSubmissionE1Test`
  (6 tests / 67 assertions) written first (`e1-pre-fix-tests.txt`: 1 passed / 5 failed
  pre-implementation); stale verifier fixture seait corrected from 1.5 to recomputed 1.8.
  Not in E-1: evidence scanning/slips/notifications (E-2), load/coverage/docs/deploy (E-3);
  P0-02 and `[OPEN]` gates remain open.

## Addendum 12 (2026-12-26) — E-Series Batch E-2 (Evidence, Slips, Notifications)

- Branch `e-series` continues from `56fe15c`; local only, no merge/push; dev `bakas`
  untouched. 18-table cap preserved (2 columns added: `grade_slips.verification_token_ciphertext`,
  `users.notifications_last_seen_at_utc`; 28 procedures / 27 EXECUTE grants / 27 migrations
  in bakas_test). Evidence directory: `C:\laragon\tmp\bakas-e-series-evidence\`.
- Before/after screenshots at 1280×900 and 390×844 in `e2-before/` and `e2-after/`:
  evidence review (Registrar + Program Head), evidence upload gradebook (correction form
  opened), notifications topbar/list (Program Head + Student), plus slip PDF renders
  (`e2-before/images/` vs `e2-after/images/`, VALID/SUPERSEDED/REVOKED at 150dpi and 46dpi;
  after renders show watermark banner, Completeness box with subject count/term/verify URL,
  slip number and QR on re-download).
- Accessibility: axe-core 4.12.1 audited 7 changed pages at 1280 and 390 (**14 audit JSON
  files, all 0 violations / 0 incomplete**). First pass found 1 violation + 1 incomplete at
  390px (long `ev1:` reference overflowed the card); fixed with `overflow-wrap: anywhere`
  (`a8bc0d8`) and re-audited clean.
- Interaction verification (`e2-interactions/interactions-log.txt` + screenshots): Program
  Head bell shows "1 unread", list shows the masked pending-decision item with no student
  name/number, Mark all as read persists (bell count clears, item remains listed as read);
  Registrar override flow (reason + confirm dialog) records the override visibly and unlocks
  the download link for the Program Head (masked view unchanged).
- Tests: `EvidenceQuarantineE2Test` 5 (pre-fix 1 passed / 4 failed), `SlipPdfCompletenessE2Test`
  3 (pre-fix 0 passed / 3 failed), `NotificationsE2Test` 4 (pre-fix 4 errors, service missing);
  stale download expectations in `EvidenceUploadTest`/`EndToEndWorkflowTest` updated for
  quarantine + override. Not in E-2: load/coverage/docs/deploy (E-3); P0-02 and `[OPEN]`
  gates remain open.

## Addendum 13 (2026-12-27) - Design Polish V-1 (password fields + loading/assurance)

- Branch `design/polish-v` from `checkpoint/pre-polish-v` (`e0c80c1`), code+tests commit
  `214be7f`; presentation/interaction only (no route/schema/procedure/auth/scope/
  masking/audit changes); local only, no merge/push/dev sync.
- Before/after: baseline = 66-screen capture of main `e0c80c1`
  (`C:\laragon\tmp\bakas-polish-v\before\screenshots`); after changed screens in
  `after\screenshots\` (login, forgot, reset, first-login password, student dashboard,
  search results, account security student/registrar, gradebook draft, registrar grade
  slips, admin user detail, notifications, instructor account security) plus loading-state
  captures in `after\loading-states\`: login button "Signing in..." + progress bar,
  page-transition overlay card (~600ms+), dashboard skeleton stat cards/table rows,
  search "Searching..." state + skeleton, revealed password with eye-off icon. Synthetic
  submit events were used to hold in-flight states for screenshots (overlay timer deferred
  for skeleton captures); no server behaviour was faked.
- Interactions verified in a real browser: eye button 44x44 inside field, input
  padding-right 52px, click toggles type password->text, aria-pressed true, aria-label
  "Hide password", focus stays on input, no navigation/submit; double-submit second
  synthetic submit prevented; button shows spinner + present-tense label, disabled,
  aria-busy; overlay appears after ~600ms with action-specific message and skeletons
  replace stat cards/tables; topbar search shows "Searching..." and results page
  announces "2 results found." via aria-live status (query not echoed).
- Accessibility: axe-core 4.12.1 audited 14 changed pages at 1280x900 and 390x844
  (**28 audit JSON files, all 0 violations / 0 incomplete**) in `after\axe\`.
- Tests: `DesignPolishV1Test` 10 (pre-fix: 0 passed / 9 failed / 1 error); stale
  "Save failed" copy assertion in `FormulaSubmissionE1Test` updated to "Couldn't save".
  Gate: build exit 0; full suite **362 passed / 5931 assertions** exit 0 (baseline
  352/5701; +10/+230); composer audit 0; npm audit 0; pint --test 0; RouteInventoryTest
  4/1575; bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229.
  Not in V-1: V-2 and V-3 batches; P0-02/UAT/[OPEN] gates remain open.

## Addendum 14 (2026-12-28) — Design Polish V-2 (tables, dates, numbers, row menus/modals, recovery codes)

- Branch `design/polish-v` continues from `f8a5c62`; code+tests commit `d41be9c`;
  presentation/interaction only (no route/schema/procedure/auth/scope/masking/audit
  changes); local only, no merge/push/dev sync. Evidence:
  `C:\laragon\tmp\bakas-polish-v\`.
- Before: 65-screen capture of the V-1 state (`v2-before\screenshots`; the 66th
  main-baseline screen is unchanged by V-2) plus 1280px table measurements on 29
  pages (`v2-before\metrics.txt`): document overflow on registrar sections
  (1316>1280) and admin users (1589>1280), actions clipped on instructor dashboard
  (table right 1294 vs panel 1223) and gradebook, inline-form row heights up to
  548px (subjects) / 267px (concerns).
- After: changed screens in `v2-after\screenshots\` and interactive states in
  `v2-after\states\` — password checklist partial/all-met (reset, first-login,
  account security; "3 of 5" then "5 of 5 password tips met", only the 15-char tip
  labelled required), student Open-concern dialog, registrar Edit-department and
  Revoke-slip dialogs, gradebook Request-correction dialog, contextual passkey
  step-up dialog (auto-opened from the real pending revoke flow; no empty progress
  artifact), recovery codes after a real Registrar rotation (nowrap codes with
  Copy / Download .txt / Print). Re-measurements (`v2-after\metrics.txt`): no
  document overflow on any of the 29 pages; sticky Actions cells sit at the panel
  edge on every actions table; edited rows are uniform (61px registrar lists,
  61px gradebook submitted rows, 126px slip rows).
- Accessibility: axe-core 4.12.1 audited 17 pages/states at 1280x900 and 390x844
  (**34 audit JSON files, all 0 violations / 0 incomplete** in `v2-after\axe\`).
  First pass had 3 color-contrast "incomplete" results solely because axe could
  not determine the native dialog background over the page; giving `.app-modal`
  itself the surface background resolved all three to 0/0 on re-audit.
- Tests: `DesignPolishV2Test` 12 (pre-fix 0 passed / 11 failed / 1 error); stale
  revoke `data-confirm` assertion in `StatusPresentationTest` updated to the
  modal/passkey hooks. Gate: build 0; full suite **374 passed / 6221 assertions**
  exit 0 (baseline 362/5931; first run 372/374 — one parallel view-compile rename
  flake + the stale assertion, both rerun green, full suite then rerun clean);
  composer audit exit 1 only from the newly published league/commonmark advisory
  PKSA-xfng-ksst-nh51 (installed 2.11.2; no dependencies changed in V-2); npm audit
  0; pint --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27
  appender 0 (migrations 28); boundary Msg 229. Not in V-2: V-3 batch; P0-02 and
  `[OPEN]` gates remain open.

## Addendum 15 (2026-12-28) — Design Polish V-3 (forms, spacing, consistency sweep)

- Branch `design/polish-v` continues from `71caf32`; separate dependency commit
  `29eecab` (league/commonmark 2.11.2 -> 2.12.0, lockfile-only, composer audit
  clean), then V-3 design commit `d6fb237`;
  presentation/interaction only; local only, no merge/push/dev sync. Evidence:
  `C:\laragon\tmp\bakas-polish-v\`.
- All-66 after set: `v3-after\screenshots\` (66 PNGs, same names/folders as Kirby's
  set) captured from a fresh synthetic fixture on `bakas_test`; the repo
  `screenshots\` folder and `screenshots.zip` were refreshed to this after set.
  Hash diff vs Kirby's original set (`v3-diff-vs-kirby.txt`): **60 changed,
  6 identical, 0 missing, 0 extra** — identical are the start page, forgot-password
  and two-factor pages (V-3 form classes have no visual effect inside the narrow
  auth card), the administrator dashboard, and both ledger-verification pages
  (unchanged views). Spot-checked: formula editor (prefilled
  "CS101 DEMO-CS-1A Grade Formula", component-type shown once, sticky weight bar,
  Version history heading), account security (two-column label/field grid, checklist
  in field column), create user (grid), public verify (BAKAS brand header).
- Accessibility: axe-core 4.12.1 audited 14 changed pages at 1280x900 and 390x844
  (**28 audit JSON files, all 0 violations / 0 incomplete**) in `v3-after\axe\`.
- Tests: `DesignPolishV3Test` 6 (pre-fix 0 passed / 6 failed). Gate: build 0; full
  suite **380 passed / 6318 assertions** exit 0 (baseline 374/6221; +6/+97);
  composer audit 0 (clean after the approved commonmark bump); npm audit 0; pint
  --test 0; RouteInventoryTest 4/1575; bakas_test restored 18/28/27 appender 0
  (migrations 28); boundary Msg 229. P0-02/UAT/[OPEN] gates remain open.

## Addendum 16 (2026-12-28) — V-Series Re-Audit Fixes (F1–F5)

- Branch `fix/v-audit-fixes` from `main` at `13c169b`; code commit `343e675`;
  presentation only; local only, no merge/push/dev sync. Evidence:
  `C:\laragon\tmp\bakas-polish-v\auditfix-after\`.
- Changed-page screenshots (10, 1280x900 full-page from a fresh synthetic fixture):
  gradebook draft (page-head subtitle, no duplicated note), submit review (page-head
  + right-aligned formatted roster numbers e.g. 80.0 / 2.6), ledger verification,
  notifications, registrar deadlines, section roster, account security, student
  deadlines, grade history, admin user detail.
- Accessibility: axe-core 4.12.1 audited those 10 pages at 1280x900 and 390x844
  (**20 audit JSON files, all 0 violations / 0 incomplete**).
- Tests: `DesignPolishAuditFixTest` 4 (pre-fix 0 passed); WorkScreensUxTest roster
  fixture enrolls a student so its table-tools assertions keep covering the
  non-empty roster (zero-row card covered by the audit-fix tests). Gate: build 0;
  full suite **384 passed / 6387 assertions** exit 0 (baseline 380/6318; +4/+69);
  composer audit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575;
  bakas_test restored 18/28/27 appender 0 (migrations 28); boundary Msg 229.
  P0-02/UAT/[OPEN] gates remain open.

## Addendum 17 (2026-12-28) — Docs Truth + CI Badge + Autocomplete Assertions

- Branch `fix/docs-truth-autocomplete` from `main` at `489cd79`; code commit
  `a9a3597` (three `autocomplete` attribute fixes + `DocsTruthAutocompleteTest`),
  then this docs commit; local only, no merge/push/dev sync. No screenshots or axe
  this batch: the change is documentation plus invisible HTML attributes, verified
  by rendered-output assertions instead (login/reset/first-login/profile/admin
  pages) — no visual change to diff.
- Autocomplete evidence (tests first, pre-fix 1 passed / 3 failed): login email
  `username` + password `current-password` already correct; reset/forgot email
  fields carried `username` (now `email`); admin-show email had no token (now
  `email`); all new-password fields already `new-password`, all current-password
  fields already `current-password`, all one-time-code fields already correct.
- Gate: build 0; full suite **388 passed / 6438 assertions** exit 0 (baseline
  384/6387; +4/+51; first run 387/388 on the known parallel Blade view-compile
  rename flake, warm-cache rerun green, full suite then rerun clean); composer
  audit 0; npm audit 0; pint --test 0; RouteInventoryTest 4/1575; bakas_test
  restored 18/28/27 appender 0 (migrations 28); boundary Msg 229.
  P0-02/UAT/[OPEN] gates remain open.

## Addendum 19 — Task 5 Automated Pre-Pass + Human Audit Fixes (2027-01-01, branch fix/task5-scroll-regions)

- Demo-seeded `bakas_test` served at `http://127.0.0.1:8129` (evidence
  `C:\laragon\tmp\bakas-task5\`): 19 screenshots (1280 full-page) + 38 axe-core 4.12.1
  audits (1280x900 + 390x844) on previously unsampled screens (admin users/detail,
  registrar departments/sections/roster/slips/approved queue/callout/notifications,
  PH queue/decision, Dean queue, VPAA queue, instructor gradebook/concern, student
  grades/concerns/slips, auditor security events).
- Result after fix: **0 violations** (38 incomplete = bell `aria-valid-attr-value`
  needs-review per page). Initial run: 1 `landmark-unique` violation (Student Concerns
  @390, duplicate "Scrollable content" regions) fixed via unique scroll-region labels
  in `app.js` (`initScrollableRegions`); re-audit clean (region labelled
  "My concerns table").
- Focus sweep (login/gradebook/PH decision/student concerns): all tabbable elements
  have accessible names.
- Human audit follow-up (2027-01-01): Tab order and zoom/360px passed; 2 findings fixed:
  1. Combined the separate "Find student" search input + Student `<select>` on
     `/registrar/slips` into one accessible searchable Student combobox
     (`data-searchable-select`, `section.panel:has(.combobox) { overflow: visible; }`,
     `.form-grid` `row-gap`). Screenshots re-captured at 1280 closed, 1280 open, and
     390 open (no clipping; axe-core **0 violations** closed and open at 1280 + 390);
     focus sweep 36 tabbable elements / 0 unnamed.
  2. Restored focus to the visible trigger on `Escape` / close for row menus
     (`details[data-row-menu]` → `<summary>`) and `<dialog data-app-modal>` modals
     (including modals opened from a row menu → menu `<summary>`), verified via
     `agent-browser` on bell, command palette, row menu, registrar modal, and student
     concern modal (`Escape` on combobox keeps focus on the input).
- Closure (2027-01-01): the tester confirmed the quick re-check of both fixes on dev
  `localhost:8000` ("Yes, its done now") — Task 5 is complete.

## Addendum 18 — Interactive UAT Wrap-Up Batch (2026-12-31, branch fix/uat-wrapup)

- Branch `fix/uat-wrapup` from `main` at `64e4b9e` (checkpoint tag
  `checkpoint/pre-uat-wrapup`); local only, no merge/push/dev sync. Evidence:
  `C:\laragon\tmp\bakas-uat-wrapup\`.
- Fixture: `bakas_test` `migrate:fresh --seed` (synthetic demo dataset served on
  `http://127.0.0.1:8129`, `APP_URL=http://127.0.0.1:8129`, server run with the
  migration login) plus a fixture add-on creating one OPEN concern ticket and four
  change requests (PH pending, Dean recommended, Registrar approved, VPAA
  post-deadline pending) for badge/callout/popover coverage.
- Changed-page screenshots (18 PNGs, 1280x900 and 390x844 full-page):
  registrar dashboard (Approved corrections badge), registrar departments (optional
  parent), registrar slips (searchable Find student filter), registrar change
  request #3 (Ready to apply callout), registrar notification popover open, PH
  dashboard (Recommendations badge), PH notification popover open, instructor
  submit review, instructor concern (OPEN: only In review offered).
- Accessibility: axe-core 4.12.1 audited those 9 states at 1280x900 and 390x844
  (18 audit JSONs): **0 violations** across all 18. Incomplete (needs review, not
  failures): 20 total = 1 `aria-valid-attr-value` per audit (18) from axe 4.12.1's
  `controlsWithinPopup` pre-check, which always flags `aria-haspopup` +
  `aria-controls` as needing review (both attributes are required on the
  notification bell) + 1 `color-contrast` on the two 1280 open-popover audits
  because the overlay partially overlaps page content (axe cannot compute the
  underlying background; text uses existing palette tokens). A
  `scrollable-region-focusable` violation found on the submit-review page at 390
  (roster table inside a scrollable panel without keyboard access after a viewport
  resize) was fixed in this batch (table wrapped in `.table-wrap`,
  `initScrollableRegions()` re-runs on resize); re-captured and re-audited → 0
  violations.
- Tests: `UatWrapupBatchTest` 7 tests / 112 assertions (pre-fix 2 passed / 5
  failed); `PermissionBoundaryTest` runtime-role sequence test (+1 test / +3
  assertions); full suite 405 passed / 6629 assertions (baseline 397/6514; +8/+115).
