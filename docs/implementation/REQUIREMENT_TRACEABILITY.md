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
