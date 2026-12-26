# Design System: BAKAS — Tamper-Evident Grade Management and Verification

Source of truth for the BAKAS user interface. Tokens and rules below are the
blueprint design system (Sections 8–9 of the final blueprint) **as implemented**
once in `resources/css/app.css` (built through Vite and loaded with `@vite` by
`layouts/app`, `layouts/auth`, `welcome`, and `slips/verify`; layout-specific
rules are scoped under `page-app` / `page-auth` / `page-public` / `page-verify`
body classes). Shared confirmation and password-toggle behaviour lives in
`resources/js/app.js` (also built through Vite). The printed slip PDF
(`resources/views/slips/pdf.blade.php`) intentionally keeps its own print
stylesheet. Implementation note: the blueprint named Tailwind CSS, Alpine and
Lucide; BAKAS instead keeps hand-written centralized CSS with the system font
stack (offline-safe, no webfont downloads) and inline SVG icons, and removed
the unused Tailwind tooling and bunny-fonts plugin in P1-11.

## 1. Visual Theme & Atmosphere

BAKAS should feel like an institutional records application: **calm, precise,
legible, restrained, and dependable**. A dark forest-green identity anchors the
sidebar and primary actions; warm amber is reserved for warnings. No decorative
security imagery, gradients, glassmorphism, animated dashboards, or neon colors.
Depth is flat by default — borders and spacing carry the hierarchy; shadows are
not used on cards or tables.

## 2. Color Palette & Roles

| Token | Hex | Role in BAKAS |
|---|---|---|
| Brand 900 (Deep Forest Green) | `#123B2A` | Sidebar background, wordmark ground — gravitas anchor of every authenticated screen |
| Brand 800 (Forest Green) | `#164C38` | Hover state for primary buttons and sidebar links; status text on tint |
| Brand 700 (Primary Green) | `#1F6B4C` | Primary buttons, links, focus outline — the main action color (white text on it: 6.43:1) |
| Ink 900 (Near-Black Green) | `#17221C` | Headings and body text (16.38:1 on white) |
| Muted 700 (Sage Grey-Green) | `#53625A` | Secondary text, notes, captions (6.44:1 on white) |
| Page Background (Pale Sage Mist) | `#F7F9F7` | Application canvas behind white cards |
| Surface (White) | `#FFFFFF` | Cards, panels, form fields |
| Border (Pale Sage Line) | `#D9E3DC` | Decorative dividers and panel edges only — never an essential control boundary (~1.31:1) |
| Control Border (Slate Sage) | `#5F7065` | Input outlines and essential control boundaries (5.26:1 on white, exceeds 3:1 non-text target) |
| Warning 700 (Warm Amber) | `#B57919` | Warning fill (e.g. Superseded slip status) — never with white text |
| Warning Text (Near-Black) | `#101A14` | Text placed on Warning 700 fill (4.84:1) |
| Danger 700 (Record Red) | `#B42318` | Error text, alerts, Revoked/Invalid status (6.57:1 on white) |
| Status tint (Brand Mist) | `#E9F2ED` | Success/status surfaces with Brand 800 text and Brand 700 border |
| Error tint (Danger Mist) | `#FDECEA` | Alert surfaces with Danger 700 text/border |

## 3. Typography Rules

- **Typeface:** system sans stack (`system-ui, -apple-system, Segoe UI, Roboto,
  Helvetica, Arial, sans-serif`) — the blueprint's Poppins/Inter preference with
  the system fallback it sanctions; no webfont downloads, so first paint is
  instant and works offline.
- **Scale:** body 16px/1.5 line-height; page titles ~22px semibold; section
  headings ~18px semibold; table text ~14px. Labels are 14px semibold.
- **Grades and numbers:** tabular alignment where columns compare values;
  a grade is always paired with its label or status text (never a bare number
  whose meaning depends on color).
- Avoid long uppercase labels and dense all-caps navigation. The BAKAS
  wordmark is the only display-cased text.

## 4. Component Stylings

- **Primary buttons:** rectangular with gently rounded corners (6px radius),
  white semibold text on Brand 700, darkening to Brand 800 on hover, with a
  2px Brand 700 focus outline. One primary action per form section.
- **Sidebar sign-out:** quiet outline button (white on transparent, pale sage
  border) in the sidebar footer — deliberately subordinate to primary actions.
- **Cards and panels:** white surfaces, 14px generously rounded corners, 1px
  Pale Sage Line border, generous internal padding (24px), no shadow. Wide
  content (tables) scrolls *inside* the panel on narrow screens.
- **Forms and inputs:** white fields, 1px Control Border outline, 6px radius,
  full width; every visible control has a programmatic label; focus shows a
  2px Brand 700 outline. Errors render in a Danger alert region (`role=alert`)
  and success in a Brand-tinted status region (`role=status`).
- **Tables:** full width, semantic `<th scope="col">` headers on a pale sage
  header row, hairline row dividers, top-aligned cells. Status is always
  communicated in words (Submitted, Past deadline, Late submissions recorded…)
  — color supports text, never replaces it.
- **Status notices:** tinted rounded boxes (see §2). Slip verification status
  is color-coded per blueprint §9.6 — Valid (brand tint), Superseded (amber
  fill with near-black text), Revoked/Invalid (danger tint) — always with the
  status word visible.
- **Secret/recovery displays:** dashed Control-Border box, monospace code,
  "shown once" warnings in plain language.

## 5. Layout Principles

- **Authenticated shell (≥768px):** fixed left sidebar, exactly 248px wide in
  Deep Forest Green, with the BAKAS wordmark, a one-line descriptor, the
  role-filtered primary navigation (landmark `nav[aria-label="Main"]`), and
  sign-out pinned to the foot. The main column centers content up to 1440px
  with 32px side padding on a Pale Sage Mist canvas. Verified live: sidebar
  computes to 248px / `rgb(18,59,42)`.
- **Narrow screens (<768px):** the shell stacks — sidebar becomes a top bar
  with wrapping horizontal navigation; content padding tightens; recovery-code
  columns reduce; panels scroll horizontally internally rather than pushing
  the page sideways. At 360px there is no page-level horizontal overflow
  (measured in Chromium; headless-Chrome 360px screenshots are cropped by
  Chrome's minimum window width and are not used as evidence).
- **Sign-in flows (branded split screen):** at desktop width the screen is
  split — a Deep Forest Green identity panel on the left (max 560px / 44%:
  shield-check brand mark in a Brand 700 tile, BAKAS wordmark, promise line,
  three check-marked principles, "Institutional prototype · synthetic data
  only" foot) and one white form card (max 420px, 14px radius) centered on the
  pale canvas at right. The sign-in card carries the email field, a password
  field with an accessible **Show/Hide** toggle (`aria-pressed` +
  `aria-label` swap, focus returns to the field), the primary Sign in button,
  a "Forgot your password?" link, and staff security guidance. Below 900px the
  identity panel compresses to a short green header (mark, wordmark, promise
  line) above the card. Verified 1280px and 500px screenshots, 360px no page
  overflow, axe 0 violations.
- **Public landing page (`/`):** Deep Forest Green header with the brand
  lockup and a white "Sign in" chip (or "Open dashboard" when signed in); a
  pale-canvas hero with an uppercase eyebrow chip, a two-line editorial
  headline, lede paragraph and primary CTA; three equal white feature cards
  (Sealed grade ledger / Multi-person corrections / Verifiable grade slips)
  each with a Brand-Mist icon tile; a brand-bordered privacy callout; and a
  quiet footer stating the prototype scope. Single column below 860px.
  Verified axe 0 violations, 360px no overflow.
- **Public verification:** one centered card (max 480px) optimized for a phone
  scanning a QR code, with the status announced via `role=status`.
- **Spacing rhythm:** 4px micro-gaps, 8–12px field rhythm, 16–24px card
  padding, 24px section separation — whitespace separates before borders do.

## 6. Accessibility Rules (as built)

- Landmarks and order: sidebar `nav` landmark, single `h1` per page, labelled
  sections (`aria-labelledby`), semantic tables with captions.
- Every input/select/textarea has a matching `<label for>`; dynamic-ID forms
  follow the same pairing. Errors use `role=alert` (with `id="form-errors"`) and
  confirmations `role=status`. Controls whose field has a validation error get
  `aria-invalid="true"` and `aria-describedby="form-errors"`.
- Focus is always visible (2px outline); sidebar links use a white focus ring
  against the dark ground. A skip link precedes the shell; the active nav link
  carries `aria-current="page"`; the main landmark has `id="main-content"`.
- Status is never color-only: every state has a text label/badge
  (StatusCatalog / `<x-status-badge>`), including destructive actions which
  also use danger styling plus a confirmation prompt.
- Verified: axe-core reported **0 violations** on 23 pages (login, public
  verification, all eight role dashboards and key screens) in the Sprint D
  0b evidence pass; an earlier pass covered login, password recovery, public
  slip verification, student deadlines, account security, and student grades.
  Contrast ratios in §2 are the blueprint's computed values; pairings should be
  re-confirmed in any future restyle. A manual screen-reader pass remains
  outstanding (see `docs/implementation/VISUAL_VERIFICATION.md`).
