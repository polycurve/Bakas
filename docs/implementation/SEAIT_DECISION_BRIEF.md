# BAKAS — SEAIT Decision Brief (for Registrar / Privacy Officer / SEAIT reviewers)

Date: 2027-01-01 (revised after the SEAIT Student Handbook 2026 alignment).
Status: **REVISED — handbook-aligned. Not a SEAIT approval record: answers below quote the
SEAIT Student Handbook 2026 (official reference copy: `docs/reference/SEAIT-Student-Handbook-2026.pdf`,
SHA-256 `8814CA5C614A8A863BE097750AE9CFE18966DB436E02F792C593935B8E56C334`). Nothing is marked
SEAIT-approved that the handbook does not state.**

Prepared by a SEAIT student developer for forwarding to the appropriate SEAIT office
(Registrar, Academic Affairs, and Privacy Officer, as indicated per item). BAKAS is a
grading workflow system (grade encoding → approvals → tamper-evident ledger → verifiable
grade slips) built from the SEAIT handbook. It has so far been tested **with synthetic
data only**; formal SEAIT UAT sign-off on a deployed HTTPS host is still outstanding.

**How to read this brief:** items marked **Answered (handbook)** cite the handbook section
and BAKAS has been aligned to it. Items marked **Partial** are answered in part by the
handbook; the remaining question is listed. Items marked **Assumption** are documented,
reversible software defaults — explicitly **not** SEAIT policy decisions — where the
handbook is silent; they are flagged for awareness and can be revisited. Open and partial
items keep a decision line; please add name / signature / date on any decision line you
complete. A returned copy is recorded in `docs/implementation/DECISION_REGISTER.md`, and
the system behavior is adjusted where a decision differs from the current default.

## Summary

| # | Question | Status | Basis / citation | Decision owner |
|---|----------|--------|------------------|----------------|
| 1 | High-assurance "final approval" step-up | **Assumption** (reversible, not SEAIT decision) | Handbook silent; security best practice, UAT-proven | SEAIT / Registrar (optional) |
| 2 | Grade-conversion rounding | **Partial** — Table 7-2 answered; rounding assumption | §7.3.1 + Table 7-2 | Registrar |
| 3 | INC / DR / GWA / honors | **Partial** — DR/GWA/honors answered; INC open | §7.3.1, §7.3.2, §7.3.4, §10.4 | Registrar |
| 4 | Attendance vs grades | **Answered** | §7.1.3 + §7.3 | Academic Affairs |
| 5 | Correction-request cutoff | **Answered** — two-week cap now enforced | §7.3.5 | Registrar |
| 6 | Downgrading a passing grade | **Answered** — stricter block kept, handbook-cited | §7.3.5(1)–(2) | Registrar |
| 7 | Program Head role | **Answered** (title/role); delegation open | §7.3.5 | Academic Affairs |
| 8 | Identity proof / `person_key` linking | **Assumption** (reversible, not SEAIT decision) | Handbook silent; identity proofing open | Admin / Registrar |
| 9 | Public slip verification privacy | **Assumption** (reversible; pending Privacy Officer approval) | Handbook silent | Privacy Officer |
| 10 | `SUBMITTED` vs `FINAL` | **Answered** — `SUBMITTED` is the releasable state | §7.3.5 | Registrar |
| 11 | Password reset for first-login accounts (`DECISION_REGISTER #78`) | **Assumption** (reversible, not SEAIT decision) | Handbook silent | SEAIT / Admin |

---

## Item 1 — "Final approval" / step-up authentication (gate 1)

**Status: Assumption — reversible, not a SEAIT decision.** The handbook does not prescribe
authentication ceremonies.

**What BAKAS does:** a hardware/OS passkey (action-bound, one-use step-up) is required for
the high-impact actions — Registrar applying a fully approved grade correction, Registrar
revoking a slip, and an Administrator resetting another user's MFA. Program Head, College
Dean, and VPAA academic decisions use a fresh TOTP code instead.

**Reasoning:** phishing-resistant step-up for the highest-impact actions is security best
practice, proven in the dev UAT (real Windows Hello ceremony); routine approver decisions
stay on fresh TOTP. The mapping is policy-toggleable (single config).

**Open for SEAIT (optional):** accept as-is, or require passkeys for PH/Dean/VPAA decisions
too.

**Decision:** ☐ Noted as assumption ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 2 — Grade-conversion rounding (gate 2)

**Status: Partial — the handbook's Table 7-2 percentage bands are authoritative; the
rounding of a raw percentage before band conversion is NOT stated in the handbook.**

**Handbook (§7.3.1 + Table 7-2):** "SEAIT adopts the following numerical grading system, as
shown in Table 7-2. The passing percentage for all academic courses is 75%, equivalent to a
grade of 3.0." Bands: 1.0: 99.4–100.0 … 3.0: 75.0–75.6; below 75% → 5.0 (no 4.0). BAKAS
implements Table 7-2 exactly.

**Remaining assumption (not a handbook rule):** raw percentage is normalized to 1 decimal
using `ROUND_HALF_UP` before the band lookup (e.g. 99.349 → 99.3, 99.350 → 99.4, 74.95 →
75.0); converter version `SEAIT-T7-2-HALFUP-V1`. This is a documented implementation
assumption — output should not be called official until the Registrar confirms the rule.

**Open for SEAIT/Registrar:** confirm `ROUND_HALF_UP` to 1 decimal, or supply the official
rule (the converter is centralized and versioned, so a change is contained but re-issues
affected grades/slips).

**Decision:** ☐ Confirm `ROUND_HALF_UP` to 1 decimal ☐ Change to: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 3 — INC / DR / GWA / honors (gate 3 + handbook 10.5)

**Status: Partial — DR, GWA, semestral honors, and Latin honors are defined in the handbook;
the INC grade definition and completion window are NOT in the handbook.**

**Handbook — DR (§7.3.1):** "DR – Dropped is a mark given to students who officially
withdrew from a previously enrolled course within the prescribed duration in section 4.6.2.
This mark carries no bearing in determining academic honors."

**Handbook — GWA (§7.3.2):** only final grades from academic courses are considered,
including NSTP; PE courses are included per CMO 39 s. 2021. Semestral GWA = all academic
courses in the semester; cumulative = all academic courses from first to final semester.
Formula: GWA = Σ(grade per course × units of the course) ÷ Σ(units of all courses taken).
Only courses enrolled in SEAIT are used.

**Handbook — Semestral Honors (§7.3.4):** President's List — semestral GWA 1.000–1.250 with
no grade below 1.5; Dean's List — semestral GWA 1.251–1.750 with no grade below 2.0; a
regular course load consistent with the prescribed curriculum is required.

**Handbook — Latin Honors (§10.4):** Summa Cum Laude — 1.000–1.250 cumulative GWA, no grade
below 1.50 in all courses; Magna Cum Laude — 1.251–1.500, no grade below 1.70; Cum Laude —
1.501–1.750, no grade below 2.00; plus conditions: only enrolled at SEAIT (no transfer
students), regular semester load from first to final term (no shifters), no more than the
maximum units prescribed, no conviction for violating school policies/handbook, no previous
degree.

**BAKAS status:** no GWA or honors computation logic exists yet (the subject
`includes_in_gwa` flag exists; DR is a mark type). The rules above are recorded for future
implementation — nothing is computed or claimed.

**Still open (not in the handbook):** INC definition, completion period, and conversion
rule. BAKAS invents no INC deadline and never auto-converts an INC.

**Decision (INC rule):** ☐ Rules supplied (attach/quote): ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 4 — Attendance vs grades (gate 4, handbook §§7.1.3 vs 7.3)

**Status: Answered — §7.1.3 + §7.3.** Both halves apply (resolving the earlier concern
that the sections conflicted):

- **§7.1.3 Maximum Allowable Absences:** a student who incurred absences (including
  absences due to tardiness in §7.1.1) in at least 20% of the total number of class hours in
  the semester shall be given a failing grade of 5.0. A faculty member may exempt students
  who exceed the 20% limit, subject to the College Dean's approval.
- **§7.3:** any addition or deduction to a student's final grade for co-curricular
  activities, attendance, or misconduct is not permitted.

**BAKAS:** no attendance logic exists and none was added (no attendance records are kept);
docs and copy were aligned to both halves and the handbook citations are recorded.

## Item 5 — Grade-correction cutoff (gate 5)

**Status: Answered — §7.3.5.**

**Handbook (§7.3.5):** "If the request is filed before the deadline, the request shall be
recommended by the Program Head and approved by the College Dean. If the request is filed
after the deadline, the request shall be approved by the Vice President for Academic
Affairs. In no case shall a request to change a grade be accepted two (2) weeks after the
deadline for grade submission."

**BAKAS:** the routing chain already matches (pre-deadline: Program Head → College Dean;
post-deadline: VPAA; requests at/after the cutoff are rejected). New in this batch: the
late-change cutoff may not exceed the submission deadline + 14 days — enforced in form
validation and in `usp_SaveClassSection` (THROW 51302), with tests and form copy. Timely
accepted requests remain actionable (no auto-expiry). Aligned and recorded.

## Item 6 — Downgrading a passing grade (gate 6)

**Status: Answered — §7.3.5(1) + §7.3.5(2).**

**Handbook (§7.3.5):** "(1) Passing grades, once encoded in the system, can no longer be
downgraded or changed to a failing grade. (2) A student who has already received a passing
grade in a subject shall not be permitted to take a re-examination for the purpose of
improving that grade."

**BAKAS:** keeps the stricter block — any numerically worse change to a passing grade
(including worse-but-still-passing, e.g. 1.4 → 1.9) is rejected (THROW 51319), and the
message now cites SEAIT Student Handbook 2026 §7.3.5(1). Relaxing the block to only
passing→failing would need SEAIT confirmation and was not done on interpretation alone. No
re-examination feature exists; the §7.3.5(2) prohibition is recorded. Aligned.

## Item 7 — Program Head mapping and delegation (gate 7)

**Status: Answered (title/role) — §7.3.5; delegation remains open.**

**Handbook (§7.3.5):** uses the title **Program Head** as the pre-deadline recommending
authority; BAKAS's canonical role is `PROGRAM_HEAD` (the handbook does not use "Department
Head").

**Still open:** the handbook does not state Program Head scope (which departments/programs)
or delegation rules; BAKAS has no delegation feature and holds linking/delegation edge
cases for review.

**Decision (delegation/scope, if any):** ☐ None/keep as-is ☐ Rule: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 8 — Identity proof and `person_key` linking (gate 8)

**Status: Assumption — reversible, not a SEAIT decision.**

**What BAKAS does:** an Administrator creates accounts only from authorized requests/lists
(allowlisted role/scope, forced password change at first login, no public sign-up, no ID
scans by default). Maker-checker independence is enforced by the immutable, server-controlled
`person_key` plus role — the requester cannot approve/apply their own request even from
another account.

**Reasoning:** preserves maker-checker integrity without inventing an identity-proofing
procedure. **Open for SEAIT/Admin:** a verified identity-linking procedure (documents,
office verification, who may link, dispute handling) does not exist yet — edge cases are
held for review.

**Decision:** ☐ Procedure supplied: ______________ ☐ Deferred
Name/Signature/Date: ______________

## Item 9 — Public grade-slip disclosure (gate 9) — Privacy Officer

**Status: Assumption — reversible, not a SEAIT decision; pending Privacy Officer approval.**

**What BAKAS does:** anyone holding a slip's verify link/QR sees only the validity status —
**Valid / Superseded / Revoked / Invalid** — plus an optional match/no-match check of
printed `SUBJECT_CODE GRADE` lines typed by the visitor. No names, student numbers, or grades
are shown; the slip number printed on the paper slip is not displayed on the public page.
The verification token is a 256-bit unguessable code (only its hash is stored); the page is
rate-limited and marked no-store. Labeled pending Privacy Officer approval; public
verification remains disabled for real records until approved (synthetic data only).

**Open for Privacy Officer:** approve as-is, approve with changes, or do not approve public
verification (verification would be login-only).

**Decision:** ☐ Approve ☐ Approve with changes: ______________ ☐ Not approved ☐ Deferred
Name/Signature/Date: ______________

## Item 10 — `SUBMITTED` vs `FINAL` lifecycle (gate 10)

**Status: Answered — §7.3.5.**

**Handbook (§7.3.5):** "Once a final grade is entered into the system, it is considered
final and may not be changed by the faculty member concerned without cause. However, if
they believe an error was made in the recorded grade, the faculty member may request a
grade change."

**BAKAS:** single-step — `SUBMITTED` is the releasable/final state; no separate release or
finalization step was invented, and post-submission changes go through the grade-change
request workflow. Aligned and documented.

## Item 11 — Password reset for first-login accounts (`DECISION_REGISTER #78`)

**Status: Assumption — reversible, not a SEAIT decision.**

**Assumed posture:** Administrator-verified accounts with forced password change and audit;
for never-activated accounts, the email reset is not the intended support path — an
Administrator reissue of a temporary password (must-change flag + audit) is the preferred
flow, because email-ownership-as-identity-proof is only sound with verified institutional
mailboxes.

**Current behavior (unchanged):** `/password/email` works for any existing account,
including `must_change_password = 1` accounts, and completing the reset clears the flag;
there is **no** Admin "reissue temporary password" action yet. Local `MAIL_MAILER=log`
(reset links in the log file) is dev-only; production uses real SMTP. The assumption is
reversible; a SEAIT/Admin decision is still welcome.

**Decision:** ☐ Noted as assumption ☐ Change to: ______________ ☐ Deferred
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

Each answer is recorded in `docs/implementation/DECISION_REGISTER.md`, the status tags are
updated, and system behavior is adjusted where a decision differs from the current default,
with tests covering any behavior change. Until a decision is recorded, the handbook-aligned
defaults and the documented assumptions above remain in force and BAKAS stays limited to
synthetic/non-real data.
