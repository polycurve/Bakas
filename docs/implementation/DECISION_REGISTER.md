# BAKAS — Decision Register

Date: 2026-12-23. Tags per implementation prompt: [OPEN], [UNVERIFIED], [UNTESTED], [NEW].
Nothing below is resolved by this document; implementation must keep gated items gated.

## Mandatory policy/interpretation gates (prompt §5)

1. **[OPEN] 3FA “final approval” vs Registrar application.** Passkey step-up is scoped to
   Registrar/Administrator actions (incl. Registrar applying a fully approved correction,
   slip revocation, another user's MFA reset). Program Head/Dean/VPAA academic decisions use
   fresh TOTP. Registrar application mapping stays labelled [NEW]/[OPEN]; obtain SEAIT
   confirmation before institutional use. Do not assign passkeys to Dean/VPAA.
2. **[OPEN]/[NEW] Grade conversion rounding.** `ROUND_HALF_UP` to 1 decimal is an
   implementation assumption, not a confirmed handbook rule. Raw % at `DECIMAL(12,8)`,
   normalized % at `DECIMAL(5,1)`, versioned centralized converter. Do not call output
   official until Registrar confirmation.
3. **[OPEN] INC/DR/GWA/honors.** INC/DR are `mark_type`s, not lifecycle states. No invented
   INC deadline/conversion; no DR reversal via ordinary correction; GWA/honors logic pending
   or policy-versioned. DR GWA exclusion provisional.
4. **[OPEN] Attendance conflict** (Handbook §§7.1.3 vs 7.3). No attendance penalties/bonuses
   or automatic grade mutations will be built.
5. **[OPEN] Correction cutoff semantics.** Two-week cutoff = intake cutoff for new requests
   (reject at/after). Timely accepted requests remain actionable; no auto-expiry, no invented
   processing deadline.
6. **[NEW] Grade downgrade.** Conservative default: block any numerically worse change from an
   already-passing result (incl. worse-but-still-passing) until SEAIT clarifies “downgraded”.
7. **[OPEN] Program Head mapping.** Prompt says Department Head; handbook says Program Head.
   Canonical `PROGRAM_HEAD` used; scope + independent/delegated approver process to confirm.
8. **[OPEN] Administrator identity proof and `person_key`.** Admin creates accounts only from
   authorized requests/lists (allowlisted role/scope, `must_change_password=1`, no public
   sign-up, no ID scans by default). `person_key` immutable, server-controlled, never from
   browser. Verified identity-linking process does not exist yet — single-account controlled
   provisioning default; linking edge cases held for review. Maker-checker must use
   `person_key`, not just distinct `user_id`s.
9. **[OPEN] Public grade-slip privacy.** Public verification returns validity/status and
   optional match/no-match only. No names, student numbers, or grades disclosed. SEAIT/
   Privacy Officer approval required before institutional use.
10. **[OPEN] `SUBMITTED` vs `FINAL`** lifecycle distinction. Kept explicit; no invented
    release step.
11. **[OPEN] SQL actor trust boundary.** Shared SQL login ≠ human actor. Laravel derives actor
    from session + Policies/Gates; procedures re-check actor/role/scope/state/rowversion as
    defense in depth. SQL Server cannot independently prove the human actor.
12. **[OPEN] 18-table cap.** See STARTUP_REPORT budget review. Skeleton sessions/cache/jobs
    tables would exceed the cap; Stage 2 must adapt/remove them and inspect every package
    migration before installing. Fortify/Passkey table count is [UNVERIFIED] until inspected.

## Stage 0 environment decisions/blockers

13. **[BLOCKER] SQL Server not installed** on the dev machine (no service/1433/sqlcmd).
    User to install SQL Server 2022 Developer, Mixed Mode, TCP/IP. All Stage 2+ DB work
    blocked until connection test passes. Conservative default: scaffold + docs only.
14. **[BLOCKER] ODBC Driver 18 not installed** (only legacy built-in driver). User to install
    Microsoft ODBC Driver 18 for SQL Server. Prefer `Encrypt=yes`, `TrustServerCertificate=no`
    with a trusted certificate once a server exists; do not disable validation as routine fix.
15. **[RESOLVED 2026-12-23] PHP sqlsrv drivers.** Installed official msphpsql 5.14.0
    (`php_sqlsrv_84_ts_x64.dll`, `php_pdo_sqlsrv_84_ts_x64.dll`, SHA-256 verified), enabled
    in `php.ini` (backup kept). Extension load verified in CLI and Apache. Connection still
    [UNTESTED] pending items 13–14.
16. **[NEW] Session/cache/queue drivers.** `.env.example` uses `file`/`file`/`sync` to protect
    the 18-table cap. Confirm in Stage 2/3 whether blueprint accepts non-database drivers.
17. **[FIXED 2026-12-23] Stale Laragon PHP profile.** Laragon profile pointed at deleted
    `php-8.3.30`; updated to `php-8.4.29-Win32-vs17-x64` and MySQL to `mysql-8.4.13.1-winx64`
    (backup kept). Verify on next Laragon start.
18. **[UNVERIFIED] Package versions.** Blueprint targets Tailwind 4.3.5 / Vite 8.4.5 /
    laravel-vite-plugin 3.2.2 / Alpine 3.17.6. Actual resolved: Tailwind 4.3.5, plugin 3.2.2,
    Vite 8.4.6. Alpine, Fortify, Passkeys, Dompdf, Bacon QR, Pest: not yet installed —
    each needs metadata/migration/security review before installation (§4.3 gate).
