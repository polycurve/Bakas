# BAKAS — SEAIT Decision Brief (for Registrar / Privacy Officer / SEAIT reviewers)

Date: 2027-01-01. Status: **DRAFT — awaiting SEAIT answers. No decision below is approved yet.**

Prepared by a SEAIT student developer for forwarding to the appropriate SEAIT office
(Registrar, Academic Affairs, and Privacy Officer, as indicated per item). BAKAS is a
grading workflow system (grade encoding → approvals → tamper-evident ledger → verifiable
grade slips) built from the SEAIT handbook. It has so far been tested **with synthetic
data only**. The 11 policy questions below must be answered before BAKAS is used with
real student data; until then the system keeps the conservative defaults described here.

**How to answer:** for each item, tick "Accept current default", write a different rule
under "Change to", or note "Deferred". Please add name / signature / date on the decision
line. A returned copy of this brief is recorded in `DECISION_REGISTER.md`, and the system
behavior is adjusted where a decision differs from the current default.

## Summary

| # | Question | Current BAKAS default | Decision owner |
|---|----------|-----------------------|----------------|
| 1 | High-assurance "final approval" step-up | Passkey for Registrar/Admin high-risk actions; fresh TOTP for PH/Dean/VPAA academic decisions | SEAIT / Registrar |
| 2 | Grade-conversion rounding | `ROUND_HALF_UP` to 1 decimal (assumption, unconfirmed) | Registrar |
| 3 | INC / DR / GWA / honors rules | No INC deadline or auto-conversion; no DR reversal by ordinary correction; GWA/honors not computed | Registrar / Academic Affairs |
| 4 | Attendance vs grades | No attendance penalty/bonus built (handbook §§7.1.3 vs 7.3 conflict noted) | Academic Affairs |
| 5 | Correction-request cutoff | Two-week cutoff rejects **new** requests at/after the deadline; timely requests stay actionable, no auto-expiry | Registrar |
| 6 | Downgrading a passing grade | Blocked (any numerically worse change), pending clarification of "downgraded" | Registrar |
| 7 | Program Head role | `PROGRAM_HEAD` per handbook replaces "Department Head"; delegation rules undefined | Academic Affairs |
| 8 | Identity proof / `person_key` linking | Single-account controlled provisioning; no identity-linking process exists yet | Admin / Registrar |
| 9 | Public slip verification privacy | Validity + optional match/no-match only; no names, student numbers, or grades shown | Privacy Officer |
| 10 | `SUBMITTED` vs `FINAL` | `SUBMITTED` is the releasable state; no separate release/finalization step invented | Registrar |
| 11 | Password reset for first-login accounts (`DECISION_REGISTER #78`) | Email reset works and clears the forced-change flag; no Admin "reissue temporary password" action exists | SEAIT / Admin |

---

## Item 1 — "Final approval" / step-up authentication (gate 1)

**Question:** Is the current split acceptable as the high-assurance model, or should
academic approvers also hold passkeys?

**Current default:** A hardware/OS passkey (action-bound, one-time step-up) is required
for Registrar actions (applying a fully approved grade correction, revoking a slip) and
for an Administrator resetting another user's MFA. Program Head, College Dean, and VPAA
academic decisions use a fresh TOTP code instead. The Registrar-application mapping is
labelled `[NEW]/[OPEN]` in our records.

**Options:** (a) Accept as-is. (b) Require passkeys for PH/Dean/VPAA decisions too
(additional enrollment effort for approvers). (c) A different rule — please specify.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 2 — Grade-conversion rounding (gate 2)

**Question:** Confirm the rounding rule used to convert a normalized percentage to the
SEAIT grade, or supply the official rule.

**Current default:** Raw percentage is kept at high precision; the normalized percentage
is rounded to 1 decimal using `ROUND_HALF_UP` (e.g. 99.349 → 99.3, 99.350 → 99.4,
74.95 → 75.0), then mapped through **SEAIT Table 7-2** bands (1.0: 99.4–100.0 …
3.0: 75.0–75.6; below 75 → 5.0; no 4.0). The converter is versioned
(`SEAIT-T7-2-HALFUP-V1`). This rounding is an implementation assumption, **not** a
confirmed handbook rule, and output should not be called official until confirmed.

**Options:** (a) Confirm `ROUND_HALF_UP` to 1 decimal. (b) Supply the official rule
(banker's rounding, truncation, other precision, etc.) — the converter is centralized
and versioned, so a change is contained but re-issues affected grades/slips.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 3 — INC / DR / GWA / honors (gate 3 + handbook 10.5)

**Question:** Provide the written rules for incomplete (INC) and dropped/withdrawn (DR)
marks, GWA computation, and honors thresholds.

**Current default:** INC and DR are mark types, not lifecycle states. BAKAS invents no
INC completion deadline and never auto-converts an INC; a DR cannot be reversed through
the ordinary grade-correction path; GWA/honors logic is pending (DR exclusion from GWA
is provisional). Nothing in this area is computed until the rules are supplied.

**Needed from SEAIT:** INC completion period and grade-conversion rule; DR reversal
rules; how GWA is computed (which marks count/excluded, weighting); honors/honor-roll
thresholds.

**Decision:** ☐ Rules supplied (attach/quote): ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 4 — Attendance conflict (gate 4, handbook §§7.1.3 vs 7.3)

**Question:** Confirm BAKAS will build **no** attendance penalty or bonus into grades.

**Current default:** No attendance penalties/bonuses and no automatic grade mutations
based on attendance. The two handbook sections appear to conflict; we built nothing
rather than guess.

**Decision:** ☐ Accept (no attendance rules in BAKAS) ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 5 — Grade-correction cutoff (gate 5)

**Question:** Confirm the two-week correction cutoff semantics.

**Current default:** The cutoff is an **intake** cutoff — new correction requests are
rejected at/after the two-week deadline. Requests accepted in time remain actionable
until decided (no auto-expiry, no invented processing deadline).

**Options:** (a) Accept. (b) Timely requests should also expire after a processing
window — please state the window. (c) Different cutoff/length.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 6 — Downgrading a passing grade (gate 6)

**Question:** Should a correction that makes an already-passing grade numerically worse
(including worse-but-still-passing, e.g. 1.4 → 1.9) stay blocked, or are some cases allowed?

**Current default:** Blocked, conservatively, until the handbook meaning of
"downgraded" is clarified. (Corrections that improve a grade, and fixes to failing
grades, follow the normal PH → Dean → Registrar approval path.)

**Options:** (a) Keep blocked. (b) Allow with the normal approval chain — please define
any allowed cases/exceptions.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 7 — Program Head mapping and delegation (gate 7)

**Question:** Confirm `PROGRAM_HEAD` (handbook term) replaces "Department Head", and
define the role's scope and delegation rules.

**Current default:** Canonical role `PROGRAM_HEAD` is used. Scope (which departments/
programs), and whether/how approval authority can be delegated to another person
(independent vs delegated approver), are undefined.

**Needed from SEAIT:** confirmation of naming/scope; delegation rules, if any.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 8 — Identity proof and `person_key` linking (gate 8)

**Question:** Define how a person's identity is verified when linking accounts, so that
maker-checker independence (the person requesting a correction must not be the one
approving/applying it) is correctly enforced.

**Current default:** An Administrator creates accounts only from authorized
requests/lists (allowlisted role/scope, forced password change on first login, no public
sign-up, no ID scans by default). Each person has an immutable, server-controlled
`person_key`; maker-checker compares `person_key`, not just distinct user accounts. No
verified identity-linking process exists yet — single-account controlled provisioning is
the default, and linking edge cases are held for review.

**Needed from SEAIT:** the identity-proofing/linking procedure (documents or office
verification, who may link, dispute handling).

**Decision:** ☐ Procedure supplied: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 9 — Public grade-slip disclosure (gate 9) — Privacy Officer

**Question:** Approve (or amend) validity-only public verification of grade slips.

**Current default:** Anyone holding a slip's verify link/QR sees only **Valid /
Superseded / Revoked / Invalid**, plus an optional match/no-match check against printed
`SUBJECT_CODE GRADE` lines typed in by the visitor. No names, student numbers, or grades
are disclosed; the page is rate-limited and marked no-store. **SEAIT/Privacy Officer
approval is required before institutional use.**

**Options:** (a) Approve as-is. (b) Approve with changes (specify). (c) Do not approve
public verification (verification would be login-only).

**Decision:** ☐ Approve ☐ Approve with changes: ______________ ☐ Not approved ☐ Deferred
Name/Signature/Date: ______________

## Item 10 — `SUBMITTED` vs `FINAL` lifecycle (gate 10)

**Question:** Is a distinct release/finalization step required after an instructor
submits a grade sheet, or is `SUBMITTED` the releasable state?

**Current default:** No release step is invented; grade entries remain `SUBMITTED`
(kept explicit in records), and slips are issued from submitted grades.

**Options:** (a) `SUBMITTED` is releasable — accept. (b) A `FINAL` release step is
required — please define who performs it and its effects (editing locks, visibility).

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 11 — Password reset for first-login accounts (`DECISION_REGISTER #78`)

**Question:** May newly provisioned accounts (forced password change on first login) use
the email password-reset flow, or must an Administrator reissue a temporary password?

**Current default:** The standard reset flow (`/password/email`) works for any existing
account, including first-login accounts, and completing it clears the forced-change
flag. There is **no** Admin "reissue temporary password" action. Email-ownership-as-
identity-proof is only sound with **verified institutional email addresses** at
provisioning time. (In local development, mail is logged to a file; production would
use real institutional SMTP.)

**Options:** (a) Allow email reset for first-login accounts; require verified
institutional emails when provisioning. (b) First-login accounts must go through an
Admin reissue (requires building that Admin action and telling the user the temporary
password through a secure channel). (c) Other rule — please specify.

**Decision:** ☐ Accept current default ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

---

## Formal UAT sign-off on the deployed HTTPS host (separate from the 11 items above)

A synthetic-data UAT was run in development (2026-12-30/31): real Windows Hello passkey
enrollment and step-ups, TOTP-attested submission, the full correction-approval chain,
slip issuance, and desktop public verification all passed. **Formal SEAIT UAT sign-off
on a deployed HTTPS instance is still outstanding** — SEAIT reviewers would run the
`UAT_MATRIX.md` / `HUMAN_TESTING_GUIDE.md` Tasks 1–4 against the deployed host (including
a phone QR scan against the public URL) and sign off. Deployment itself is currently on
hold pending the decisions above.

**SEAIT reviewer sign-off:** ☐ Approved ☐ Approved with conditions ☐ Not approved
Name/Signature/Date: ______________

---

## After this brief is returned

Each answer is recorded in `docs/implementation/DECISION_REGISTER.md` (gates 1–10 and
#78), the `[OPEN]` tags are updated, and system behavior is adjusted where a decision
differs from the current default, with tests covering any behavior change. Until a
decision is recorded, the defaults above remain in force and BAKAS stays limited to
synthetic/non-real data.
