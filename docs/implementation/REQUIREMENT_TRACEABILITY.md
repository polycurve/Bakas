# BAKAS — Requirement Traceability

Date: 2026-12-23. Source: `00_Master_Registry.md` (v1.0) in the handoff package.
Status key: **Not implemented** = no BAKAS code exists yet (Stage 0 skeleton only).
Every row must be updated with real files/routes/tables/tests as stages land; a feature is
complete only when persistence, authorization, validation, audit/ledger effects, error
handling and tests work together (implementation prompt §6, Stage 10).

## Functional requirements

| ID | Requirement | Planned module (registry) | Main tables | Planned evidence | Status |
|---|---|---|---|---|---|
| FR-01 | Authenticate user, protected session | Authentication | users | Login/session security tests | Not implemented |
| FR-02 | Enroll and enforce staff MFA | MFA and Passkey Assurance | users | Staff blocked pre-TOTP tests | Not implemented |
| FR-03 | Admin account management (no grade privileges) | User Administration | users, audit_logs | Allowlist/anti-escalation tests | Not implemented |
| FR-04 | Departments, terms, subjects, sections | Academic Structure | academic_departments, academic_terms, subjects, class_sections | CRUD/uniqueness/scope tests | Not implemented |
| FR-05 | Enrollments and rosters | Enrollment and Roster | enrollments | Duplicate/cross-section tests | Not implemented |
| FR-06 | Versioned course grading formula | Gradebook and Formula Engine | grade_formula_versions | Weight=100.00 + immutability tests | Not implemented |
| FR-07 | Component scores, provisional grade | Gradebook and Formula Engine | grade_entries | Bounds + conversion-boundary tests | Not implemented |
| FR-08 | Submit/lock grade sheet with attestation | Submission and Attestation | grade_entries, grade_ledger, ledger_head | Atomicity/MFA/lock tests | Not implemented |
| FR-09 | Request justified grade correction | Change-of-Grade Workflow | grade_change_requests | Route-window/prohibition tests | Not implemented |
| FR-10 | Program Head recommendation (pre-deadline) | Academic Approval | grade_change_approvals | Scope/separation tests | Not implemented |
| FR-11 | College Dean approval (pre-deadline) | Academic Approval | grade_change_approvals | Fresh-TOTP/independence tests | Not implemented |
| FR-12 | VPAA post-deadline decision | Academic Approval | grade_change_approvals | Intake-cutoff/fresh-TOTP tests | Not implemented |
| FR-13 | Apply fully approved correction | Grade Application | grade_entries, grade_ledger | Transaction/rowversion/ledger tests | Not implemented |
| FR-14 | Student sees own grades/history | Student Grade Portal | grade_entries (scoped) | IDOR/ownership tests | Not implemented |
| FR-15 | Issue term grade slip | Grade Slip Service | grade_slips | One-current-valid-slip tests | Not implemented |
| FR-16 | Public slip verification | Public Verification | grade_slips (hash only) | Disclosure/rate-limit tests | Not implemented |
| FR-17 | Grade concerns | Concern Ticketing | grade_concern_tickets | Ownership/no-grade-mutation tests | Not implemented |
| FR-18 | Deadlines / INC-DR tracker | Deadline and Incomplete Mark Tracker | class_sections, grade_entries | No-invented-INC-policy tests | Not implemented |
| FR-19 | Ledger verification + reconciliation | Integrity Ledger | grade_ledger, ledger_head | Chain/current-state mismatch tests | Not implemented |
| FR-20 | Audit events + restore evidence | Security Monitoring and Recovery | audit_logs | Read-only audit + restore drill | Not implemented |

## Non-functional requirements

| ID | Quality | Target (registry) | Status |
|---|---|---|---|
| NFR-01 | Performance | Page ≤2s @10 concurrent; 100k ledger verify ≤30s on recorded hardware | Not implemented / not measured |
| NFR-02 | Availability/recovery | Encrypted restore drill; RPO ≤24h, RTO ≤4h (prototype) | Not implemented / not drilled |
| NFR-03 | Integrity | Grade mutation + ledger append atomic | Not implemented |
| NFR-04 | Confidentiality | No cross-student access | Not implemented |
| NFR-05 | Authentication | Staff password+TOTP; action-bound passkey for high-risk ops | Not implemented |
| NFR-06 | Usability | Keyboard-operable, visible labels/errors, no color-only meaning | Not implemented |
| NFR-07 | Accessibility | Aim WCAG 2.2 AA; no claim without measurement | Not implemented |
| NFR-08 | Maintainability | Thin controllers, services/policies, migrations, tests | Skeleton only |
| NFR-09 | Compatibility | Edge/Chrome; responsive from 360px | Not implemented |
| NFR-10 | Scalability | Synthetic targets: 10k students, 1k sections, 100k grade events, 1M audit events | Not implemented |
| NFR-11 | Privacy | Synthetic data; no public grade-list disclosure | Constraint noted |
| NFR-12 | Security | OWASP Top 10:2025 / ASVS 5.0.0 as checklists; no certification claim | Not implemented |

## Security controls (from blueprint/prompt §7)

Server-side authn/authz/scope/ownership/validation on every route; IDOR, privilege-escalation,
CSRF, XSS, SQLi, upload, mass-assignment negative tests; TOTP replay, recovery-code reuse,
session fixation, passkey replay/expiry tests; person-level maker-checker (`person_key`);
direct-SQL and stored-procedure permission negative tests; ledger tamper/concurrency tests;
slip forgery/disclosure tests. **None implemented yet — all planned for Stages 3–9 with
executed evidence recorded per stage.**

## Stage 2 schema status (2026-12-24)

Schema and least-privilege baseline exist; **no application-level requirement is implemented**.
Tables exist, but the 25 caller-facing business procedures are still pending, so every
FR row above stays **Not implemented** until its service, route, authorization and tests land.

- Migrations (16 files, dependency order): `2026_12_24_000000_create_password_reset_tokens_table.php`
  (framework table), `000001_create_academic_departments`, `000002_create_users`,
  `000003_create_academic_terms`, `000004_create_subjects`, `000005_create_class_sections`,
  `000006_create_enrollments`, `000007_create_grade_formula_versions`, `000008_create_grade_entries`,
  `000009_create_grade_change_requests`, `000010_create_grade_change_approvals`,
  `000011_create_grade_slips`, `000012_create_grade_concern_tickets`, `000013_create_grade_ledger`,
  `000014_create_ledger_head`, `000015_create_audit_logs` — plus
  `2026_12_24_133259_create_core_ledger_audit_procedures.php` (internal `usp_AppendLedgerEvent`,
  owner-executed `usp_AppendAuditLog`). Verified on SQL Server 2025: 17 physical tables
  (15 application + `migrations` + `password_reset_tokens`), 33 FKs, 26 CHECK constraints,
  3 filtered unique indexes, 11 `rowversion` columns.
- `tests/Feature/SchemaTest.php` (5 tests, pass via RefreshDatabase on `bakas_test`): table
  list/count 17, `ledger_head` singleton row, filtered unique indexes present, `role_code`
  CHECK rejects an unknown role, `entry_state`/`mark_type` remain separate concepts.
- `tests/Feature/PermissionBoundaryTest.php` (7 tests, pass): runtime login may SELECT the 15
  business tables only; INSERT/UPDATE/DELETE denied; internal `usp_AppendLedgerEvent` EXECUTE
  denied; owner-executed `usp_AppendAuditLog` writes through the ownership chain; forbidden
  sensitive keys in `details_json` rejected; grant gate throws when procedures are missing;
  PDO sqlsrv session runs with QUOTED_IDENTIFIER=1 and ANSI_NULLS=1.
- FR-01 … FR-20: **Not implemented at application level** (tables exist; business procedures
  and all application layers are pending). NFR rows unchanged.
