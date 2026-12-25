# BAKAS — Browser / Visual Verification Record (Stage 9–10 addendum)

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
