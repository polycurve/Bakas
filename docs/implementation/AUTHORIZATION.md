# BAKAS Authorization Model (P2-06)

Date: 2026-12-26. This file documents the **policy-equivalent authorization
enforcement** for resources that are not Eloquent models (BAKAS uses query
builder reads and stored-procedure writes), alongside the Laravel policy that
covers the Eloquent `User` resource.

## Policy classes

- `app/Policies/UserPolicy.php` (registered for `App\Models\User` in
  `AppServiceProvider::boot()`): `viewAny`, `view`, `create`, `update`,
  `resetMfa` are allowed only to `ADMINISTRATOR`. `AdminUserController` checks
  `Gate::forUser($user)->allows('viewAny', User::class)` before every admin
  action (administrators have no grade privileges).
- All other main resources use the documented equivalent below. They are
  enforced server-side on every request; the stored procedures repeat the
  checks fail-closed so a direct procedure call cannot bypass the HTTP layer.

## Documented equivalent per main resource

| Resource | HTTP/controller layer | Storage/procedure layer (fail-closed) |
|---|---|---|
| Users / accounts | `role` middleware + `UserPolicy` (admin only); self-service routes require the owner; sensitive updates require fresh password + TOTP + reason | `usp_ProvisionUser`, `usp_UpdateUserAccount` (admin actor, allowlist, self-change/last-admin guards), `usp_ResetUserMfa` (admin, not self) |
| Academic structure (departments, terms, subjects, sections, enrollments) | `role:REGISTRAR` routes; Admin has no grade/structure route | `usp_SaveAcademic*`, `usp_SaveSubject`, `usp_SaveClassSection`, `usp_SaveEnrollment` require active REGISTRAR actor |
| Formulas / grade entries | `role:INSTRUCTOR` + `GradebookController::instructorSection()` (assigned instructor, 404/403); students only see own `SUBMITTED`/`FINAL` entries in `StudentPortalController` queries | `usp_SaveGradeFormula`, `usp_SaveGradeDraft`, `usp_SubmitGradeSheet` require assigned instructor, OPEN section, deadline, complete roster |
| Grade corrections | `role` middleware for each queue; `ChangeQueueController::show()` scope: requester, section instructor, assigned Program Head/College Dean, VPAA for post-deadline, Registrar; `decide()` enforces stage/route; `ChangeApplicationController::apply()` Registrar-only; higher-level review screen hides maker-checker/decided rows | `usp_CreateGradeChangeRequest` (assigned instructor only), `usp_RecordGradeChangeDecision` (stage/role, assigned approver fail-closed, maker-checker `person_key`, fresh TOTP), `usp_ApplyApprovedGradeChange` (Registrar, APPROVED only, rowversion/ledger guards) |
| Grade slips | Registrar-only issue/revoke routes; student PDF route owner-only with `verifiedSnapshot()`; public verify/compare returns status/match only | `usp_IssueGradeSlip`, `usp_RevokeGradeSlip` (Registrar actor, sequence ID, ledger event, supersede/revoke rules) |
| Concern tickets | `ConcernController`: owner student, assigned instructor of the section, assigned staff, or Registrar; students cannot PATCH | `usp_CreateGradeConcernTicket` (own enrollment only), `usp_UpdateGradeConcernTicket` (responder scope + legal state transitions; never mutates grades) |
| Evidence | `EvidenceController`: requester, assigned approvers, Registrar; private disk outside webroot; sha256-verified download | upload/evidence rule enforced in `GradeChangeRequestController` before transaction; scanner fail-closed when configured |
| Ledger / audit views | role-gated Registrar/Auditor read-only routes; Auditor redacted security-events view masks IP and omits user-agent/details | `usp_AppendLedgerEvent` ungranted to app role; app role has SELECT + EXECUTE only; `LedgerVerifier` is read-only and never repairs |

## Runtime / request controls

- `role` middleware (`EnsureUserHasRole`) guards every role route group.
- `EnforceSessionPolicy` fails closed on every authenticated request: active
  account, no forced password change, staff TOTP confirmed, explicit session
  start + matching `session_epoch`, 30-minute idle timeout and 8h staff / 12h
  student absolute lifetime.
- High-risk Registrar/Administrator actions require a one-use, action-bound
  passkey step-up marker; staff TOTP steps are consumed atomically.
- `SecurityHeaders` adds `X-Content-Type-Options`, `X-Frame-Options`,
  `Permissions-Policy`, a baseline CSP and `Referrer-Policy` (public slip
  verification keeps its stricter `no-referrer`).
- Admin search escapes `LIKE` wildcards (`%`, `_`, `[`, `\`) with `ESCAPE '\'`.
- Recovery codes are matched with constant-time `hash_equals` comparisons over
  every stored code, without early exit (`RecoveryCodeMatcher`).
- Trusted proxies are configured explicitly via `TRUSTED_PROXIES` (empty by
  default; never trust `X-Forwarded-*` from untrusted clients).

## Tests

`tests/Feature/Security/HardeningTest.php`, `PoliciesTest.php`,
`KeyRotationTest.php`, `XssEscapingTest.php`, `CsrfProtectionTest.php`,
`ScopeAndConcernPolicyTest.php`, `PermissionBoundaryTest.php`, and
`RoleDashboardScopeTest.php` exercise these layers.
