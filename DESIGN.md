# Design System: BAKAS — Tamper-Evident Grade Management and Verification

Source of truth for the BAKAS user interface. Tokens and rules below are the
implemented **tokens v2** design system in `resources/css/app.css` (built through
Vite and loaded with `@vite` by `layouts/app`, `layouts/auth`, `welcome`, and
`slips/verify`; layout-specific rules are scoped under `page-app` / `page-auth` /
`page-public` / `page-verify` body classes). Shared browser behaviour lives in
`resources/js/app.js`. The printed slip PDF (`resources/views/slips/pdf.blade.php`)
intentionally keeps its own print stylesheet.

Implementation note: the blueprint named Tailwind CSS, Alpine, Poppins and Lucide.
BAKAS keeps hand-written centralized CSS with self-hosted fonts and inline SVG
icons, and removed the unused Tailwind tooling and bunny-fonts plugin in P1-11.
Batch U-1 (design/UI/UX upgrade) added self-hosted variable fonts, the Lucide
icon component, tokens v2 and restyled shared components without changing any
backend behavior, routes or permission boundaries.

## 1. Visual Theme & Atmosphere

BAKAS should feel like an institutional records application: **calm, precise,
legible, restrained, and dependable**. A dark forest-green identity anchors the
sidebar and primary actions; pale sage carries the canvas; warm amber is reserved
for warnings; record red marks errors and revocations. No decorative security
imagery, gradients, glassmorphism, animated dashboards, or neon colors. Depth is
restrained: hairline borders and spacing carry most hierarchy, with subtle
institutional elevation (`--shadow-xs/sm/md`) on cards, auth panels and raised
surfaces. Motion is limited to 150–200ms ease transitions on hover/focus and is
disabled under `prefers-reduced-motion: reduce`.

## 2. Color Palette & Roles

| Token | Hex | Role in BAKAS |
|---|---|---|
| Brand 900 (Deep Forest Green) | `#123B2A` | Sidebar background, wordmark ground, landing header — gravitas anchor of every authenticated screen |
| Brand 800 (Forest Green) | `#164C38` | Hover state for primary buttons and sidebar links; success text on tint |
| Brand 700 (Primary Green) | `#1F6B4C` | Primary buttons, links, focus outline — the main action color |
| Brand 600 | `#2A7D5B` | Secondary accent / interactive border hover |
| Brand 100 | `#D7E8DE` | Subtle brand hairline/border tint |
| Brand 50 | `#EEF5F0` | Subtle hover/selected surface tint |
| Ink 900 (Near-Black Green) | `#17221C` | Headings and body text |
| Ink 700 | `#2E3D35` | Secondary headings and metadata values |
| Muted 700 (Sage Grey-Green) | `#53625A` | Secondary text, notes, captions, table header text |
| Page Background (Pale Sage Mist) | `#F7F9F7` | Application canvas behind white cards |
| Surface / Surface Raised (White) | `#FFFFFF` | Cards, panels, form fields |
| Border (Pale Sage Line) | `#D9E3DC` | Decorative dividers and panel edges only — never an essential control boundary |
| Control Border (Slate Sage) | `#5F7065` | Input outlines and essential control boundaries (5.26:1 on white, exceeds 3:1 non-text target) |
| Warning 700 (Warm Amber) | `#B57919` | Warning fill (e.g. Superseded slip status, warning badge) — never with white text |
| Warning Text (Near-Black) | `#101A14` | Text placed on Warning 700 fill |
| Danger 700 (Record Red) | `#B42318` | Error text, alerts, Revoked/Invalid status, destructive buttons |
| Danger 900 | `#8F1C13` | Danger button hover |
| Info 700 | `#255B86` | Informational text and links-in-context |
| Info 50 | `#EAF2F8` | Informational surface tint |
| Neutral 50 | `#F1F4F2` | Neutral badge/surface tint |
| Success Light | `#8FC7A6` | Decorative check icons on Brand 900 surfaces |
| Status tint (Brand Mist) | `#E9F2ED` | Success/status surfaces with Brand 800 text and Brand 700 border |
| Error tint (Danger Mist) | `#FDECEA` | Alert surfaces with Danger 700 text/border |
| On-brand muted | `#BFD3C7` | Secondary text on Brand 900 surfaces |

### Computed contrast ratios (WCAG 2.x relative luminance)

| Text / foreground | Background | Ratio | Use |
|---|---|---|---|
| Ink 900 `#17221C` | Surface `#FFFFFF` | **16.38:1** | Body text, headings |
| Ink 900 `#17221C` | Page `#F7F9F7` | **15.48:1** | Text on canvas |
| Ink 900 `#17221C` | Brand 50 `#EEF5F0` | **14.79:1** | Text on subtle tint |
| Ink 700 `#2E3D35` | Surface `#FFFFFF` | **11.44:1** | Metadata values |
| Muted 700 `#53625A` | Surface `#FFFFFF` | **6.44:1** | Secondary text, captions |
| Muted 700 `#53625A` | Page `#F7F9F7` | **6.08:1** | Notes on canvas |
| Muted 700 `#53625A` | Neutral 50 `#F1F4F2` | **5.81:1** | Neutral badge text |
| Brand 700 `#1F6B4C` | Surface `#FFFFFF` | **6.43:1** | Links, focus ring |
| Brand 800 `#164C38` | Surface `#FFFFFF` | **9.88:1** | Emphasis text |
| Brand 600 `#2A7D5B` | Surface `#FFFFFF` | **5.02:1** | Accent/hover text |
| White `#FFFFFF` | Brand 700 `#1F6B4C` | **6.43:1** | Primary button text |
| White `#FFFFFF` | Brand 800 `#164C38` | **9.88:1** | Primary hover text |
| White `#FFFFFF` | Brand 900 `#123B2A` | **12.46:1** | Sidebar/header text |
| Brand 800 `#164C38` | Status tint `#E9F2ED` | **8.65:1** | Success/status text |
| Brand 700 `#1F6B4C` | Status tint `#E9F2ED` | **5.63:1** | Status border / text on tint |
| Warning text `#101A14` | Warning 700 `#B57919` | **4.84:1** | Warning badge/superseded text |
| Danger 700 `#B42318` | Surface `#FFFFFF` | **6.57:1** | Error/danger text and white text on danger button |
| Danger 700 `#B42318` | Danger mist `#FDECEA` | **5.75:1** | Alert/error badge text |
| Info 700 `#255B86` | Surface `#FFFFFF` | **7.19:1** | Info text |
| Info 700 `#255B86` | Info 50 `#EAF2F8` | **6.36:1** | Info badge text |
| Info 700 `#255B86` | Page `#F7F9F7` | **6.80:1** | Info text on canvas |
| On-brand muted `#BFD3C7` | Brand 900 `#123B2A` | **7.93:1** | Sidebar/auth secondary text |
| Success Light `#8FC7A6` | Brand 900 `#123B2A` | **6.46:1** | Decorative icons on dark |
| Placeholder `#6B7A71` | Surface `#FFFFFF` | **4.52:1** | Input placeholder text |
| White `#FFFFFF` | Danger 900 `#8F1C13` | **8.96:1** | Danger button hover text |
| Control border `#5F7065` | Surface `#FFFFFF` | **5.26:1** | Non-text control boundary (≥3:1 target) |

Border `#D9E3DC` on white is ≈1.31:1 and is used only for decorative dividers,
never as the sole boundary of an interactive control.

## 3. Typography Rules

- **UI typeface:** self-hosted **Inter** (variable weight 100–900, Latin subset,
  woff2, `font-display: swap`) from `resources/fonts/inter-latin-wght-normal.woff2`
  (SIL Open Font License, `resources/fonts/LICENSE-Inter.txt`).
- **Display typeface:** self-hosted **Inter Tight** (variable weight 100–900,
  Latin subset, woff2, `font-display: swap`) from
  `resources/fonts/inter-tight-latin-wght-normal.woff2` (SIL Open Font License,
  `resources/fonts/LICENSE-Inter-Tight.txt`) for page/section headings, hero,
  brand wordmark and large stat numbers. Letter-spacing is tighter on headings
  (`-0.015em` to `-0.025em`).
- **Offline-safe:** both fonts are bundled through Vite from the repository; no
  CDN, Google Fonts or runtime network request is required.
- **Scale (tokens):** `--text-xs` 12px (`0.75rem`) for captions/badges/table
  headers; `--text-sm` 14px (`0.875rem`) for labels, buttons, table cells, notes;
  `--text-base` 16px (`1rem`) for body and form controls; `--text-lg` 20px
  (`1.25rem`) section headings; `--text-xl` 24px (`1.5rem`) page titles;
  `--text-2xl` 32px (`2rem`) stat values and the landing hero headline
  (`clamp(1.75rem, 4vw, 2rem)`).
- **Numbers:** tables, stat values, recovery-code lists and code blocks use
  tabular numerals (`font-variant-numeric: tabular-nums`); a grade is always
  paired with its label or status text (never a bare number whose meaning depends
  on color). Display decimals are fixed per column type (`NumberFormat`):
  Raw % max 2 decimals, Normalized % 1 decimal, SEAIT grade 1 decimal, weights
  2 decimals — stored precision is untouched.
- Avoid long uppercase labels and dense all-caps navigation. Uppercase is limited
  to the small landing eyebrow chip. Field labels are 14px semibold; helper text
  and captions are 12–14px muted.

## 4. Icon System

- **Lucide** icons are embedded as inline SVG through the Blade component
  `<x-icon name="..." :size="16|20|24" label="..." />` backed by
  `App\Support\Ui\IconCatalog` (`app/Support/Ui/IconCatalog.php`) and
  `resources/views/components/icon.blade.php`.
- One grid (`viewBox="0 0 24 24"`), one stroke width (`1.75`), round caps/joins,
  `currentColor` stroke, `fill="none"`. Allowed sizes are 16, 20 and 24 (an
  unsupported size falls back to 20). Unknown icon names throw at render time to
  catch typos.
- **Accessibility:** decorative icons are `aria-hidden="true" focusable="false"`;
  standalone icons supply `label="..."` and render `role="img"` with
  `aria-label`, never both. Icons never replace text for status.
- **Licensing:** Lucide ISC License (`resources/icons/LICENSE-Lucide.txt`).
- **Coverage:** icons are used across alerts/status banners, status badges, pagination,
  auth/brand points, landing feature marks, the sign-in action, every sidebar navigation
  item, dashboard stat cards, primary/secondary actions, empty states, search results and
  the command palette. Table action rows adopt icons in the work-screen batch (U-3).

## 5. Tokens v2

- **Palette:** see §2. Tints and semantic tokens expose `--color-surface`,
  `--color-surface-raised`, `--color-border`, `--color-text`, `--color-muted`,
  `--color-accent`, `--color-success(--surface)`, `--color-warning(-text)`,
  `--color-danger(-surface)`, `--color-info(-surface)`. Existing blueprint token
  names (`--brand-900`, `--ink-900`, `--status-bg`, etc.) remain the underlying
  source so all layouts share one source of truth in `resources/css/app.css`.
- **Spacing scale:** 4 / 8 / 12 / 16 / 24 / 32 / 48 px (`--space-1`…`--space-12`).
- **Radius scale:** 6px (`--radius-sm`), 10px (`--radius-md`), 14px
  (`--radius-lg`), pill (`--radius-pill`).
- **Elevation:** `--shadow-xs` (inputs/buttons), `--shadow-sm` (panels/cards),
  `--shadow-md` (auth card/public verification/raised surfaces) — soft, low-spread
  green-tinted shadows only.
- **Motion:** `--transition-fast: 150ms ease`, `--transition-base: 180ms ease`;
  all motion disabled under `prefers-reduced-motion: reduce`.

## 6. Component Stylings

- **Primary buttons (`button[type="submit"]`, `.btn-primary`):** inline-flex,
  44px minimum height, 8px radius, 14px semibold white text on Brand 700, hover
  Brand 800 with subtle shadow, 2px Brand 700 focus outline at 2px offset. One
  primary action per form section. Icons inside buttons are 16–20px, separated by
  8px (`gap`).
- **Secondary/icon buttons (`button[type="button"]`, `.toggle-button`):** white
  surface, 44px min height, Control Border outline, Brand 700 text, Brand 50
  hover. The sidebar sign-out is a quiet white outline button on Brand 900.
- **Danger buttons (`.button-danger`):** Danger 700 fill with white text, Danger
  900 hover; exact class attribute `button-danger` preserved (destructive
  confirmation remains `data-confirm`, announced in words).
- **Inputs/selects/textareas:** 44px minimum height, 16px text (prevents mobile
  zoom), 8px radius, Control Border outline, white surface, subtle xs shadow;
  hover Brand 700 border; focus 2px Brand 700 outline plus soft brand ring;
  invalid fields (`aria-invalid="true"`) use Danger 700 border and a faint danger
  canvas. Placeholder text is `#6B7A71` (AA against white). Labels are 14px
  semibold; errors use a Danger `role="alert"` panel (`id="form-errors"`) and
  confirmations a Brand-tinted `role="status"` panel, both with icons.
- **Badges** (`.badge`, `badge--success|info|warning|danger|neutral`): pill
  shape, 12px semibold text, icon (14px) + text label; success tint is Brand Mist
  with Brand 800 text/Brand 700 border; info is Info 50/Info 700; warning is
  Warning 700 fill with Warning Text; danger is Danger Mist with Danger 700;
  neutral is Neutral 50 with Muted 700. Status is always in words.
- **Alerts and status notices:** flex layout with a leading icon, 10px radius,
  12px/14px padding, 14px text. `role="alert"` uses Danger Mist/Danger 700;
  `role="status"` uses Brand Mist/Brand 800. Long lists wrap cleanly.
- **Cards and panels (`section.panel`, `.stat-card`, public cards):** white
  surfaces, 14px radius (stat cards 12px), 1px Pale Sage Line border, generous
  padding (24px panels), restrained `--shadow-sm`. Wide tables scroll inside the
  panel on narrow screens. Stat cards show a 32px display-font tabular number
  over a 14px muted label.
- **Tables:** full width, semantic `<th scope="col">` headers, sticky header on
  Brand-tinted surface (`#EEF3F0`), 14px text, 12px/14px cell padding, hairline
  row dividers, subtle zebra and Brand 50 hover rows, tabular numerals, top-aligned
  cells, wraps inside a horizontally scrollable panel on mobile. Status always
  communicated in words (Submitted, Past deadline, Late submissions recorded…).
  Column priorities (Design Polish V-2): term/section codes nowrap (`.col-nowrap`),
  subject titles truncate with a `title` tooltip (`.col-title`), numeric columns
  right-aligned tabular (`.col-num`), deadline columns wrap the relative hint under
  the date (`.col-date`); the Actions column is sticky-right (`.actions-col` /
  `.actions-cell`) inside a `.table-wrap` scroll region so it is never clipped at
  1280px — wide tables scroll horizontally beneath it. Row actions live in a
  `⋯ Actions` row menu; inline row edit/revoke/concern/correction forms moved into
  native `<dialog>` modals (`x-app-modal`) so row heights stay uniform.
- **Pagination:** 44px touch targets, 8px radius, Current page in Brand 700 with
  white text and `aria-current="page"`, chevron icons on Previous/Next, accessible
  summary line.
- **Secret/recovery displays:** dashed Control-Border box on `#FBFCFB`,
  monospace tabular codes, readable contrast, "shown once" warnings in plain
  language.
- **Slip verification status:** `role="status"` box with 24px icon and bold
  status text — Valid (Brand Mist), Superseded (Warning 700 with near-black
  text), Revoked/Invalid (Danger Mist) — always with the status word visible.

## 7. Layout Principles

- **Authenticated shell (≥768px):** fixed left sidebar, 248px wide in Deep Forest
  Green (collapses to a 76px icon rail; the collapsed state is announced via
  `aria-expanded` and persisted in `localStorage`), with the BAKAS shield-check mark and
  wordmark, one-line descriptor, grouped role-filtered navigation (Overview,
  role workspace/approvals/administration/audit, Account; landmark
  `nav[aria-label="Main"]`; 44px items with icon + label; `aria-current="page"` with
  Brand 700 active state), a user card (initials avatar, display name, humanized role
  badge) and subordinate outline sign-out pinned to the foot. The workspace column holds
  a sticky 68px topbar (breadcrumbs `nav[aria-label="Breadcrumb"]` with
  `aria-current="location"`, current page title, global search form with labelled input
  and 44px submit, palette trigger with `Ctrl K` chip) above the main column (max width
  1440px, 32px side padding).
- **Global search (read-only):** the topbar form submits `GET /dashboard?q=...` (no new
  route). Results render in a labelled `<section class="search-results panel">` above the
  dashboard with Sections, Subjects and Students groups, a clear-search link and an empty
  state. Scope mirrors existing role access: Registrar all sections/subjects and student
  records; Instructor assigned sections, their subjects and enrolled students; Program
  Head assigned sections or department fallback with student references masked exactly
  via `StudentReference`; College Dean same section scope with full references; VPAA only
  records tied to post-deadline requests; Student own submitted/final sections/subjects
  (never drafts or other students); Administrator student account metadata only;
  Auditor no directory results. Wildcards `%`, `_`, `[` are literal (`ESCAPE '\'`);
  grade values are never selected or rendered; search writes no audit rows.
- **Command palette (Ctrl/Cmd+K):** modal dialog triggered by the topbar button or the
  keyboard shortcut; lists navigation/actions filtered server-side by role
  (`NavigationCatalog::paletteCommands`), filters client-side as you type, supports
  ArrowDown/ArrowUp, Enter activation, Escape close and Tab focus trapping, and restores
  focus on close. The topbar also carries the notification bell (Batch E-2):
  a 44px link with unread-count badge (`data-notification-bell`,
  `data-notification-count`) derived from audit/ledger events.
- **Mobile (<768px):** the sidebar becomes a left drawer (`min(288px, 86vw)`) with a
  dimmed overlay, opened from the topbar menu button (44px), closed by overlay click,
  Escape or following a link; JS traps focus inside the open drawer and restores focus to
  the menu button on close. Sidebar collapse is hidden on mobile. Topbar wraps into two
  rows (menu/title/palette icon; full-width search) with no page-level horizontal
  overflow at 390px.
- **Role dashboards:** every dashboard uses stat cards (40px brand-mist icon tile, 32px
  display-font tabular value, 14px label, 12px one-line context), one `data-primary-action`
  Brand 700 button per role, secondary outline buttons, and dashed empty states (icon tile,
  explanation, next action). Recent activity is limited to data the role already sees:
  Registrar recent grade slips, Administrator accounts needing attention, Auditor recent
  audit events; queue dashboards use their scoped request tables; instructor/student use
  their own section/grade/slip tables. No fake charts and no invented `[OPEN]` policy copy
  (no GWA/honors/rounding/deadline rules).
- **Sign-in flows (branded split screen):** at desktop width the screen is split
  — Deep Forest Green identity panel on the left (max 560px / 44%: shield-check
  icon mark in a Brand 700 tile, BAKAS wordmark, promise line, three check-marked
  principles with icons, prototype footer) and a white form card (max 420px, 14px
  radius, `--shadow-md`) centered on the canvas at right. The card carries the
  email field, password field with a single in-field eye / eye-off icon button
  at the right edge (44px target; `aria-pressed` + `aria-label` swap
  "Show password"/"Hide password"; field keeps full width with right padding so
  text never runs under the icon; one shared `x-password-field` component),
  primary Sign in button with log-in icon,
  recovery link and staff guidance. Below 900px the identity panel compresses to
  a green header above the card.
- **Public landing page (`/`):** Deep Forest Green header with brand lockup and
  a white Sign in/Open dashboard chip (with icon, 44px min height); pale-canvas
  hero with eyebrow chip, display-font headline, lede paragraph and primary CTA;
  three equal white feature cards (Sealed grade ledger / Multi-person corrections
  / Verifiable grade slips) with Brand-Mist icon tiles using the icon component; a
  brand-bordered privacy callout; quiet footer. Single column below 860px.
- **Public verification:** one centered card (max 480px, `--shadow-md`) optimized
  for a phone scanning a QR code, status announced via `role="status"` with icon.
- **Spacing rhythm:** 4px micro-gaps, 8–12px field rhythm, 16–24px card padding,
  24px section separation — whitespace separates before borders do.

## 8. Work-Screen Interaction Patterns (Batch U-3, extended E-1)

- **Formula editor (E-1):** per-component dynamic rows (add/remove/rename code, label,
  maximum score, weight %) on U-1 tokens/icons; live weight total (`data-weight-total`,
  `aria-invalid` on weights until exactly 100.00%, submit blocked with clear message);
  component type display (“Weighted component”); passing threshold display (75.0% / SEAIT
  3.0, existing converter bands); read-only advanced definition JSON preview in a
  `<details>` (`data-formula-preview`), noscript JSON fallback; hidden `definition_json`
  serialization unchanged so canonical JSON/hash stay identical.
- **Gradebook grid:** spreadsheet-style table with sticky header and sticky student column,
  formula summary chip (name, version, component weights/max), completeness meter
  (`role="progressbar"` with submitted/total counts), autosave indicator
  (`Saving…` / `Saved HH:MM`, live region), per-component weighted subtotal, live raw /
  normalized / SEAIT grade preview computed from the server-provided formula/bands
  (advisory; server authoritative), inline per-cell validation (`aria-invalid`,
  `data-cell-error`), keyboard navigation (ArrowUp/Down across rows, ArrowLeft/Right at
  field edges, Enter next cell, Tab natural), unsaved-changes `beforeunload` guard.
  Autosave uses the existing PUT draft endpoint/form action (debounced `fetch` with
  CSRF/session), no new routes; draft/submit semantics unchanged. After submission the
  section is locked: the gradebook shows a submitted-and-locked banner
  (`data-section-locked`), hides autosave/draft controls, and 422 autosave errors surface
  the server message inline + in the autosave indicator/toast.
- **Evidence scanning panel (Batch E-2):** upload form notes quarantine semantics;
  review Evidence panel shows scan state (`data-evidence-scan-state` clean/unscanned
  badge), a locked download banner while unscanned, Registrar-only rescan and
  reasoned audited override forms (confirm dialog). Downloads stay server-blocked
  (423) until CLEAN or override; never claims scanned when it was not.
- **Slip PDF completeness (Batch E-2):** issued and re-downloaded PDFs carry a
  status watermark/banner (VALID/SUPERSEDED/REVOKED + SLIP #n) and a Completeness
  statement (subject count, term, slip number, verify URL + QR). Re-downloads
  recover the verify URL from the encrypted token; raw token never stored plaintext.
- **Notification center (Batch E-2):** topbar bell with unread count, list page with
  per-item icon/title/detail/time/Open link and Mark all as read; items derived from
  audit/ledger events against a per-user last-seen marker (no new table). Text has
  no student identity or grade values. Queued email mirrors behind
  `BAKAS_NOTIFICATIONS_EMAIL_ENABLED` (default off).
- **Queue/review polish:** review screen has an Evidence panel (reference, guarded
  download link for `ev1:` uploads, privacy note), clearer decision guidance; Program
  Head masking and unassigned-approver labelling unchanged.
- **Registrar/admin lists:** `table[data-table-enhance]` with a compact `.table-tools` toolbar
  (client-side filter over visible rows, sortable headers as header text + sort-arrow
  icon with `aria-sort` preserved, compact-density toggle, current-page row
  count/page-size selection, live row count)
  and mobile card layout under 768px using `data-label` per cell; no new endpoints.
- **Confirmation modal:** destructive forms keep `data-confirm` plus a `data-confirm-record`
  naming the record; the browser confirm is replaced by an accessible `alertdialog`
  (`aria-modal`, Cancel/Confirm, Escape/backdrop cancel, focus restore). Passkey-resumed
  forms still bypass the prompt.
- **Passkey step-up dialog:** the step-up panel is a contextual native `<dialog>`
  (`x-app-modal passkey-modal`) shown only once a protected action is pending
  (`data-passkey-auto-open`) or opened from its trigger; progress step list
  (`data-passkey-steps`, `aria-current="step"`), progress states
  (`data-passkey-progress-state`: idle/waiting/verifying/complete/error), skeleton
  while waiting/verifying, status live region hidden until it has text (no empty
  progress-bar artifact); WebAuthn ceremony remains human-pending (P0-02) and
  is never faked.
- **TOTP enrollment + password strength/checklist:** three-step indicator on staff
  enrollment and recovery-code acknowledgement; advisory strength meter plus a live
  checklist on every new-password field — "At least 15 characters (required)" is the
  only enforced tip; uppercase/lowercase/number/symbol are labelled
  "Recommendations for a stronger password" and never block submission; check icons
  flip live with an `aria-live` summary ("N of 5 password tips met") and no layout
  shift (server rules unchanged).
- **Feedback:** flash success renders in a bottom-right toast region (`role="status"`,
  `aria-live="polite"`, icon + plain words; JS toasts clone success/error templates with
  `circle-check` / `circle-alert` icons), errors remain inline `role="alert"` panels.
- **Loading & assurance (Design Polish V-1):** thin brand-green indeterminate top
  progress bar on every navigation/form submit; submit buttons swap to a spinner +
  present-tense label (`data-loading-label`, e.g. "Signing in…", "Saving draft…",
  "Submitting grade sheet…", "Issuing slip…") with `aria-busy` + disabled to make
  double-submit impossible; a centered page-transition overlay card (spinner + one
  action-specific reassuring line) appears only after ~600 ms and never outlives the
  request (download responses skip the overlay); skeleton placeholders replace dashboard
  stat cards, tables and notification lists after ~250 ms of pending navigation; top
  search shows a "Searching…" button state and the results panel announces its count
  via `aria-live` (query text is never echoed); gradebook autosave uses
  "Saving… / Saved HH:MM / Couldn't save — retry" and error toasts; passkey buttons show
  "Verifying passkey…" / "Adding passkey…" while busy. Indeterminate indicators only —
  no fake percentages; motion disabled under `prefers-reduced-motion`.
- **Dates, numbers & recovery codes (Design Polish V-2):** every displayed timestamp
  renders through `x-human-date` in Philippine Time (Asia/Manila, UTC+8) —
  "Jan 11, 2027, 10:58 AM" with an exact Manila+UTC `title`, ISO `datetime`, and a
  relative hint ("in 3 days", "2 hours ago") where helpful; each affected page carries
  one `data-timezone-note` stating times are shown in Philippine Time while BAKAS
  stores UTC (stored values and `datetime-local` UTC inputs unchanged; term start/end
  dates render date-only). Recovery codes never wrap mid-code (`white-space: nowrap`)
  and offer Copy codes / Download .txt / Print codes with print styles that hide the
  shell chrome.
- **Forms, page heads & empty states (Design Polish V-3):** single-column forms are
  capped at 640px (`.form-narrow`: auth forms, registrar create/roster forms);
  account-security, issue-slip, create-user and admin-update forms use a two-column
  label/field grid at ≥900px (`.form-grid`, 150–190px label column; password fields,
  strength blocks and notes stay in the field column, submit buttons span). Key list
  pages share a `.page-head` pattern (title + `.page-subtitle` + optional primary
  action in `.page-head-actions`), and empty lists render `.empty-state` cards
  (icon, title sentence, helpful note/next action) instead of bare paragraphs.
  The formula editor prefills a subject+section name suggestion, shows the
  component-type note once (page guidance), spaces the Version history heading, and
  keeps the total-weight bar sticky while editing. The public slip-verify page
  carries the BAKAS brand header; the slip PDF footer prints the human
  Philippine-Time issuance date. Re-audit follow-ups (F1–F5) completed the
  page-head pattern on the remaining screens, added zero-row registrar empty
  states, formatted the submit-review roster numbers, humanized the notification
  email timestamp, and guarded `NumberFormat::weight(null)`.
- **Public copy:** landing adds “What each slip status means” plain-language guide; public
  verification adds a matching status meaning line. No `[OPEN]` policy rules (GWA, honors,
  rounding, deadlines) are invented.

## 9. Accessibility Rules (as built)

- Landmarks and order: sidebar `nav` landmark, single `h1` per page, labelled
  sections (`aria-labelledby`), semantic tables with captions where present.
- Every input/select/textarea has a matching `<label for>`; dynamic-ID forms
  follow the same pairing. Errors use `role="alert"` (with `id="form-errors"`) and
  confirmations `role="status"`. Controls whose field has a validation error get
  `aria-invalid="true"` and `aria-describedby="form-errors"`.
- Focus is always visible (2px outline; offset 1–2px); sidebar links use a white
  focus ring against the dark ground. A skip link precedes the shell; the active
  nav link carries `aria-current="page"`; the main landmark has `id="main-content"`.
- Interactive controls meet 44px minimum touch targets (buttons, inputs, nav
  links, pagination). Reduced motion is respected globally.
- Status is never color-only: every state has a text label/badge
  (StatusCatalog / `<x-status-badge>` with icon + word), including destructive
  actions which use danger styling plus a confirmation prompt.
- Automated verification: axe-core reports **0 violations / 0 incomplete** on the 24
  audited desktop pages (login, landing, public verification, eight role dashboards and
  13 key screens), on all eight dashboards at 390px, on 390px login, and on the search
  results view in the Batch U-2 evidence pass (see `VISUAL_VERIFICATION.md`). Batch U-3
  re-audited 24 desktop pages and 14 work-screen views at both 1280 and 390 (28 audit
  files, total 52 zero-violation/zero-incomplete audits). Keyboard/autosave checks cover the
  gradebook grid preview/save/keyboard path, confirmation modal naming/cancel, table tools,
  password strength live text, and the U-2 shell keyboard checks. §2 ratios are computed;
  pairings should be re-confirmed in any future restyle. A manual screen-reader pass
  remains outstanding.
