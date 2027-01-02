[![CI](https://github.com/polycurve/Bakas/actions/workflows/ci.yml/badge.svg)](https://github.com/polycurve/Bakas/actions/workflows/ci.yml)

# BAKAS — Tamper-Evident Grade Management and Verification System

BAKAS is a web application that helps a school or college manage academic grades with
integrity from start to finish: instructors encode grades using approved grading formulas,
submit them under attestation, and corrections follow a multi-person approval chain. Every
grade decision is sealed into a tamper-evident ledger that authorized staff can verify at any
time, so unauthorized changes are detectable rather than hidden. Students can see their own
grades and history, raise concerns, and receive signed grade slips that anyone can verify
publicly — by scanning a QR code — without exposing any personal grade information.

BAKAS was built as an academic prototype from a design blueprint grounded in the SEAIT
Student Handbook (2026), using synthetic data only.

![BAKAS landing page](docs/assets/landing.png)
*The BAKAS landing page.*

![BAKAS sign-in page](docs/assets/login.png)
*Sign-in: branded identity panel alongside the sign-in card, password show/hide, recovery link
and security guidance.*

## What BAKAS does

- **Academic structure** — the Registrar maintains departments, terms, subjects, class
  sections, rosters, and grading deadlines.
- **Gradebooks with versioned formulas** — instructors configure weighted grading formulas
  (components must total exactly 100%), encode component scores, and see provisional
  percentages converted to grades using the institution's grade table.
- **Attested submission** — submitting a grade sheet locks it, requires a signed attestation,
  and confirms identity with a fresh one-time code. Submitted grades cannot be edited directly.
- **Corrections with approvals** — to fix a submitted grade, the instructor files a justified
  request with supporting evidence (an uploaded private file or a recorded reference).
  Uploaded evidence is malware-scanned when a scanner is configured; otherwise it is
  quarantined as unscanned (downloads blocked) until a clean scan or a reasoned,
  audited Registrar override. The
  Program Head recommends, the College Dean approves before the deadline, or the VPAA decides
  after it. The Registrar then applies the approved change. The same person can never request,
  recommend, and approve their own change. Approval queues link to a review screen; rows for
  sections with no assigned approver are marked "Unassigned approver".
- **Deadline and incomplete-mark tracking** — upcoming and missed deadlines, late submissions,
  and INC/DR marks are flagged for follow-up. BAKAS only alerts; it never invents completion
  rules or converts marks automatically.
- **Student portal** — students view only their own grades and grade history, open concerns
  about a grade, and download their own grade slips.
- **Grade concerns** — students raise queries tied to their own enrollment; authorized staff
  respond. Resolving a concern never changes a grade by itself.
- **Signed grade slips with public verification** — the Registrar issues a PDF grade slip with
  a QR code and a random verification link. Issued and re-downloaded slips carry a status
  watermark (VALID/SUPERSEDED/REVOKED + slip number) and a completeness statement (subject
  count, term, verify URL). The public verification page shows only
  *Valid*, *Superseded*, *Revoked*, or *Invalid* — never names, student numbers, or grades —
  and can optionally compare lines printed on a paper slip (match / no match).

![Public slip verification showing only a validity status](docs/assets/slip-verification.png)
*Public verification discloses validity only — no personal data.*

- **Transparency and audit** — an append-only, hash-chained ledger records grade submissions,
  applied corrections, and slip events. Staff can verify the chain and reconcile it against
  current grades; mismatches are reported as evidence for investigation, never silently
  repaired. Auditors get read-only, redacted security-event views.
- **Notifications** — a topbar bell and notification list surface pending decisions,
  submissions, correction outcomes, slip events, and concern updates for the signed-in
  role scope, derived from the audit/ledger record with a per-user last-seen marker.
  Notification text never contains student identity details or grade values. Optional
  queued email mirrors are off by default.
- **Account security** — passwords are at least 15 characters and hashed with Argon2id
  (existing bcrypt hashes verify and upgrade on next login); staff must use two-factor
  authentication, students may opt in, recovery codes are single-use, sensitive actions (such
  as applying a correction, revoking a slip, or resetting another user's MFA) require a fresh
  passkey confirmation, and expiring sessions end automatically.
- **Role dashboards** — each role lands on its own scoped dashboard (actionable queues,
  sections, slips, audit or account summaries) and never sees counts from another scope;
  students see only their own submitted/final grades and slips.

## Who uses BAKAS

| User | What they do in BAKAS |
|---|---|
| Registrar | Sets up terms, subjects, sections, and rosters; applies approved corrections; issues and revokes grade slips; verifies the ledger |
| Instructor | Encodes grades for assigned sections, submits grade sheets, requests justified corrections, answers student concerns |
| Program Head | Recommends or rejects pre-deadline corrections |
| College Dean | Approves or rejects recommended corrections |
| VPAA | Decides post-deadline corrections within the allowed window |
| Student | Views own grades and history, raises concerns, downloads own slips |
| Administrator | Creates and manages accounts and protected MFA recovery — with no access to grades |
| Auditor | Read-only ledger verification and redacted security events |
| External verifier | Checks a slip's validity publicly, with no account and no grade disclosure |

## How a grade becomes trustworthy

1. The Registrar sets up the term, subject, section, roster, and deadlines.
2. The instructor builds the grading formula (weights totaling 100%) and encodes scores.
3. The instructor submits the sheet with an attestation and a fresh one-time code; entries lock.
4. Each submitted grade is sealed into the tamper-evident ledger.
5. If a correction is needed, it travels the approval chain above and is applied by the
   Registrar as a new sealed ledger event — the original record remains in history.
6. Students see the result, and anyone can verify the final slip with its QR code.

## Principles

- **Separation of duties:** nobody can approve their own correction, and account
  administrators cannot touch grades at all.
- **No direct grade editing:** grades change only through the approved workflow, with the
  before-and-after values recorded.
- **Tamper-evidence over trust:** the ledger makes unauthorized changes detectable, and
  verification tools report problems instead of hiding them.
- **Privacy by default:** students see only their own records; the public slip check reveals
  validity only; audit views are redacted.
- **Least privilege:** the application database account can read records and call approved
  operations, but cannot directly rewrite grade tables.
- **Evidence handled safely:** uploaded supporting documents are stored privately outside the
  webroot, hash-checked on download, malware-scanned when a scanner is configured, and
  quarantined as unscanned (download-blocked) until scanned clean or Registrar-overridden
  with a recorded reason.

## Technology

Laravel 13 (PHP 8.4) on Apache/Laragon, Microsoft SQL Server, and a responsive Blade
user interface following the institutional design system in [DESIGN.md](DESIGN.md).
Styles and shared browser behaviour are built through Vite into `public/build` from
`resources/css/app.css` and `resources/js/app.js` (hand-written CSS; self-hosted Inter /
Inter Tight fonts, no external requests).
Grade slips are generated as PDF with QR codes. See the setup guide for full requirements.

## Getting started

Requirements: PHP 8.4 with SQL Server drivers, SQL Server, Composer, and Node/npm for
the Vite asset build (Windows/Laragon setup is documented in detail).

→ Follow **[docs/implementation/SETUP_GUIDE.md](docs/implementation/SETUP_GUIDE.md)** to
install, build assets (`npm ci; npm run build`), create the databases, run migrations,
provision database permissions, and start the site. Then open `http://bakas.test/health` —
it should report the database as `ok`. For a synthetic demo dataset, use the guarded
seeder and walkthrough in [docs/implementation/DEMO_RUNBOOK.md](docs/implementation/DEMO_RUNBOOK.md).

## Documentation

| Document | What it covers |
|---|---|
| [DESIGN.md](DESIGN.md) | Visual design system: colors, typography, layout shell, components |
| [docs/implementation/FINAL_HANDOVER.md](docs/implementation/FINAL_HANDOVER.md) | Orientation to the delivered system and its current state |
| [docs/implementation/ROLE_GUIDE.md](docs/implementation/ROLE_GUIDE.md) | What each role can do, screen by screen |
| [docs/implementation/SETUP_GUIDE.md](docs/implementation/SETUP_GUIDE.md) | Offline installation, operations, backup/restore, configuration |
| [docs/implementation/UAT_MATRIX.md](docs/implementation/UAT_MATRIX.md) | Acceptance evidence and the human UAT checklist |
| [docs/implementation/STAGE_AUDIT.md](docs/implementation/STAGE_AUDIT.md) | Stage-by-stage audit of the blueprint against the built system |
| [docs/implementation/HUMAN_TESTING_GUIDE.md](docs/implementation/HUMAN_TESTING_GUIDE.md) | Step-by-step guide for the remaining human-run verifications (authenticator, screen reader, UAT, policy decisions) |
| [docs/implementation/VISUAL_VERIFICATION.md](docs/implementation/VISUAL_VERIFICATION.md) | Browser, accessibility, and PDF/QR verification records |
| [docs/implementation/DEMO_RUNBOOK.md](docs/implementation/DEMO_RUNBOOK.md) | Guarded synthetic demo seeder, accounts, walkthrough, slip verification, tamper demo |
| [docs/implementation/DEPLOYMENT_CHECKLIST.md](docs/implementation/DEPLOYMENT_CHECKLIST.md) | Production deployment checklist, secrets guidance, backup/restore runbook (tested drill) |
| [docs/implementation/AUTHORIZATION.md](docs/implementation/AUTHORIZATION.md) | Policy layer and documented authorization enforcement matrix |
| [docs/implementation/DECISION_REGISTER.md](docs/implementation/DECISION_REGISTER.md) | Policy gates, handbook-aligned answers, and reversible assumptions |
| [docs/implementation/SEAIT_DECISION_BRIEF.md](docs/implementation/SEAIT_DECISION_BRIEF.md) | SEAIT decision brief: handbook-answered items, partial items, assumptions, remaining open questions |
| [docs/reference/SEAIT-Student-Handbook-2026.pdf](docs/reference/SEAIT-Student-Handbook-2026.pdf) | Official SEAIT Student Handbook 2026 reference copy (grading §7.3, attendance §7.1.3, honors §10.4, Table 7-2) |

## Project status

BAKAS is a **working prototype using synthetic data only**. The full grade lifecycle —
structure, gradebook, attested submission, corrections, student portal, slips with public
verification, ledger verification, audit views, evidence quarantine/scan handling, and the
notification center - is implemented on `main` (E-Series and V-Series merged) and covered by an automated test suite (`php artisan test --compact`: 462 tests / 7403 assertions, SQL Server;
18 tables, 30 procedures, 29 procedure grants + 1 sequence grant). CI runs gitleaks full-history secret scanning, PHPStan level 5 (`phpstan.neon`), Pint, dependency audits, and PHP coverage via pcov gated on critical modules (`scripts/coverage-gate.php`); latest CI run: 91.87% lines (5934/6459, CI run 53323171958).
It is **not production-ready or certified**: the SEAIT Student Handbook 2026 alignment
(official reference copy at `docs/reference/SEAIT-Student-Handbook-2026.pdf`) answered most
policy questions (attendance, correction cutoff, downgrade prohibition, Program Head title,
grade finality) and recorded the GWA/honors rules, while some decisions remain open
(grade-rounding confirmation, INC rules, INC/rounding/optional assumption confirmations, and
Privacy Officer approval for public slip disclosure). The dev synthetic interactive UAT run
(including real Windows Hello passkey enrollment/step-up) is recorded, while formal SEAIT UAT
sign-off remains pending. See [docs/implementation/DECISION_REGISTER.md](docs/implementation/DECISION_REGISTER.md)
for the recorded open items.

## License

Released under the MIT License — see [LICENSE](LICENSE). BAKAS is an academic prototype;
use synthetic data only and do not deploy it with real student records without institutional
approval and review. Built on Laravel (MIT licensed).
