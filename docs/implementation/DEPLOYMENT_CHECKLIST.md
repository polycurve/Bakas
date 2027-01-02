# BAKAS — Production Deployment Checklist & Backup/Restore Runbook

Status: deployment **readiness** documentation (Batch E-3.4, 2026-12-26). No production
deployment is performed by this document. Counts below are the current verified state:
**430 tests / 6895 assertions**, 18 tables, 28 procedures, 27 EXECUTE grants + 1
sequence UPDATE grant (`dbo.seq_grade_slip_id`), 30 migrations. The dev synthetic
interactive UAT run (including real Windows Hello passkey ceremony) is recorded; formal
SEAIT UAT sign-off, the remaining SEAIT policy questions (INC, rounding, optional
assumptions), and the Privacy Officer public-verification approval remain open and are
**not** closed by deploying.

## 1. Host prerequisites

| Component | Required | Notes |
|---|---|---|
| SQL Server | 2022 (CI uses `mcr.microsoft.com/mssql/server:2022-latest`, Developer edition in CI only) | Production edition/licensing is the institution's decision. |
| PHP | 8.4 CLI + web SAPI | Extensions: `sqlsrv`, `pdo_sqlsrv`, `mbstring`, `intl`. |
| sqlsrv driver | **5.13.3 pinned in CI** (`sqlsrv-5.13.3`, `pdo_sqlsrv-5.13.3`) | PECL does not publish `5.14.0` for Linux, so CI installs `5.13.3` via `shivammathur/setup-php` and asserts `phpversion("sqlsrv") === "5.13.3"` and `phpversion("pdo_sqlsrv") === "5.13.3"` (no silent fallback). Local Windows dev runs `5.14.0+21120`; keep Linux CI/prod on `5.13.3` until a newer release is published on PECL. |
| ODBC | Microsoft ODBC Driver 18 (`msodbcsql18`) + `unixodbc-dev` on Linux | Required by sqlsrv. |
| Node | 24 (build only) | `npm ci && npm run build` at deploy time. |
| Scanner | Windows Defender `MpCmdRun.exe` **or** ClamAV wrapper | See §4 — `BAKAS_EVIDENCE_SCAN_COMMAND` **must** be set in production. |
| Queue worker | Required only if `BAKAS_NOTIFICATIONS_EMAIL_ENABLED=true` and `QUEUE_CONNECTION` is not `sync` | Queued mailables otherwise sit unsent. |

## 2. Environment variables (production `.env`)

Secret values come from the deployment secret store / pipeline secrets — never commit `.env`.

| Variable | Production guidance |
|---|---|
| `APP_NAME`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<host>` | `APP_URL` must be the real HTTPS origin (passkey/WebAuthn requires a secure context). |
| `APP_KEY` | Generate once (`php artisan key:generate`). **Back it up in escrow**: it encrypts TOTP secrets and slip verification-token ciphertexts. Losing/rotating it casually makes those unrecoverable; there is no APP_KEY rotation re-encryption flow. |
| `DB_CONNECTION=sqlsrv`, `DB_HOST`, `DB_PORT=1433`, `DB_DATABASE`, `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE=false` | Set `DB_TRUST_SERVER_CERTIFICATE=true` only for the local/lab exception. |
| `DB_USERNAME` / `DB_PASSWORD` (web process) | **Runtime least-privilege login** (`bakas_app_login`): SELECT on business tables + EXECUTE via provisioning (§3). Never connect the web app as `db_owner`/`sa`. |
| Migration login (deploy step only) | `bakas_migration_login` (`db_owner`) used only by the migration step via a separate deploy env (CI pattern: `.env.migration`). Do not leave it in the web process env. Provisioning step 1 supplies passwords via sqlcmd env scripting variables, never argv. |
| `LEDGER_HMAC_KEY_VERSION=v1` (or current), `LEDGER_HMAC_KEY_V1`, `LEDGER_HMAC_KEY_V2` | ≥32 chars each; generate with `openssl rand -hex 32` (or equivalent 256-bit). Keys live **outside SQL Server** and are never stored in the DB. Rotation = add new version, set active, keep old keys configured (historical events verify with their own `key_version`). |
| `SLIP_SIGNING_KEY_VERSION`, `SLIP_SIGNING_KEY_V1`, `SLIP_SIGNING_KEY_V2` | Separate purpose from ledger keys; same generation/rotation rules. Old slips verify with their recorded signing key version. |
| `BAKAS_EVIDENCE_SCAN_COMMAND`, `BAKAS_EVIDENCE_SCAN_TIMEOUT_SECONDS=60` | **Operator duty — must be set** (§4). Empty = uploads quarantined unscanned by design. |
| `BAKAS_NOTIFICATIONS_EMAIL_ENABLED=false` (default) | Enable only with working `MAIL_*` + queue worker. In-app notifications work regardless. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Only needed when notification email is enabled. Use `log` driver in staging drills. |
| `SESSION_DRIVER`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_LIFETIME` | Keep encryption on and the session cookie Secure (HTTPS required — pair with the TLS edge below). `database` driver assumes the sessions table exists in provider sites that use it - verify against `.env.example` defaults for this codebase before changing. |
| Strict-Transport-Security (HSTS) | Sent automatically **only on HTTPS responses** (`max-age=31536000; includeSubDomains`) — terminate TLS at the edge or behind a trusted proxy that forwards the original scheme (`TRUSTED_PROXIES`); never expect it on plain-HTTP local dev. |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `database`/`array` per host topology; if not `sync`, run a queue worker (`php artisan queue:work`) under systemd/service supervision. |
| `TRUSTED_PROXIES` | Empty unless behind a trusted reverse proxy (comma-separated IPs/CIDRs or `*`). Never trust forwarded headers from untrusted clients. |

Secrets hygiene: pipeline/secret-store injection only; `.env` file permissions restricted to
the web/deploy user; keys never printed in logs or tickets; rotate on personnel change per
institution policy (ledger/slip: add version + flip active; APP_KEY: plan a maintenance
window — see above).

## 3. Deploy sequence

1. **Backup first** (§5). Verify the backup with `RESTORE VERIFYONLY`.
2. Pull the exact release tag/commit; `composer install --no-interaction --prefer-dist`.
3. `npm ci && npm run build`.
4. Migrate with the **migration** login: `php artisan migrate --env=migration --force`
   (CI pattern). Migrations are additive: column adds are guarded, procedure changes are
   `CREATE OR ALTER`; `down()` methods intentionally do not drop objects (earlier
   migrations own rollback drops — restore from backup to roll back schema).
5. Provisioning (sysadmin/migration privileges, passwords via env vars only):
   `01_create_logins.sql` (once per instance) → `02_configure_database.sql` →
   `03_grant_application_execute.sql` (must end at **27 EXECUTE grants + UPDATE on
   `dbo.seq_grade_slip_id`**, appender `usp_AppendLedgerEvent` ungranted; the gate throws
   51090 if a required procedure is missing and 51091 if the slip sequence is missing).
   **Existing databases after a code update:** re-run `03_grant_application_execute.sql`
   (idempotent) so `bakas_application_role` receives the `UPDATE` grant on
   `dbo.seq_grade_slip_id`; without it, grade-slip issuance fails with `Msg 229` under the
   runtime login.
6. Ensure `storage/app/private/evidence/` exists and is writable by the web user
   (evidence files live outside the webroot). `php artisan config:cache` after env is final.
7. Restart web SAPI; confirm `GET /health` returns `database: ok`.
8. Smoke checks: staff login + TOTP; passkey area loads (real ceremony recorded in dev UAT 2026-12-30/31; production HTTPS ceremony is part of sign-off);
   instructor gradebook draft save; Registrar slip issue + public verify of the issued link;
   evidence upload shows scan state; notification bell renders; `/registrar/ledger/verify`
   shows valid chain.

Dev `bakas` sync plan (merge-time, **not performed in E-3**): apply migrations
`2026_12_26_180000/180001` (E-1), `2026_12_26_180100` (E-2.2 ciphertext column),
`2026_12_26_180200` (E-2.3 last-seen column + `usp_MarkNotificationsRead`),
`2026_12_26_180300` (ledger envelope validation) and `2027_01_01_000001` (SEAIT Student
Handbook 2026 alignment: two-week cutoff cap + handbook-cited downgrade message) via the
migration login, then provisioning `02` + `03` (grant gate → 27 EXECUTE grants + 1 sequence UPDATE grant), then verify
18 tables / 28 procedures / ledger chain still valid.

## 4. Evidence scanner operator duty (mandatory)

- Set `BAKAS_EVIDENCE_SCAN_COMMAND` in production (see `MALWARE_SCANNING.md` for the
  verified Windows Defender template; on Linux wrap ClamAV `clamscan` so infected maps
  to wrapper exit **2**, clean **0**, anything else unavailable → fail-closed).
- Without it, uploads are quarantined as **unscanned**: visible state on the review
  screen, downloads blocked (423) until a clean rescan (Registrar) or a reasoned,
  audited Registrar override. The app never claims scanned when it was not.
- Infected/unavailable scans reject the upload before any DB row/file persists and
  write a `SECURITY/EVIDENCE_SCAN_REJECTED` audit row.
- Operator cadence: confirm the command runs on the host (`MpCmdRun`/clamscan present),
  daily directory scan on hosts with real evidence, immediate scan after any 409
  integrity failure. Quarantine procedure: do not download/open; move file out of the
  evidence directory; record threat name; notify Registrar/Administrator.

## 5. Backup & restore runbook

Scheduled native SQL Server backups are the institution's DBA responsibility (the app
does not schedule them). Minimum: full backup before every deploy/migration and daily
full backups retained per institution retention policy, with periodic restore drills.

```sql
-- Backup (verify immediately)
BACKUP DATABASE [bakas] TO DISK = N'<backup-path>\bakas-YYYYMMDD-HHMM.bak'
  WITH INIT, CHECKSUM;
RESTORE VERIFYONLY FROM DISK = N'<backup-path>\bakas-YYYYMMDD-HHMM.bak' WITH CHECKSUM;
```

Restore (maintenance window; stop the web app first):

```sql
ALTER DATABASE [bakas] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;
DROP DATABASE [bakas];
CREATE DATABASE [bakas];
RESTORE DATABASE [bakas] FROM DISK = N'<backup-path>\bakas-...bak'
  WITH REPLACE, CHECKSUM;
-- re-apply provisioning 02/03 if the restored copy predates them, then:
-- php artisan migrate --env=migration --force   (migration login, if rolling forward)
```

After restore: restart web SAPI, `GET /health`, open Ledger verify (chain +
reconciliation must be valid), confirm `ledger_head.last_sequence` matches the backup
point, and spot-check one slip public verification.

### Tested drill (Batch E-3.4, disposable `bakas_test`)

Executed 2026-12-26 against `bakas_test` seeded with the synthetic demo dataset
(3 ledger events, 1 VALID slip): native backup (259,129,344 bytes, CHECKSUM) →
`RESTORE VERIFYONLY` valid → drop/recreate database → `RESTORE ... WITH REPLACE` →
post-restore counts identical (18 tables, 3 ledger events, head sequence 3) →
`LedgerVerifier::report()` valid before and after (chain valid, 3 events checked,
0 reconciliation mismatches). Full log:
`C:\laragon\tmp\bakas-e-series-evidence\e3-restore-drill.txt`
(harness: `e3-restore-drill.ps1`, verifier: `e3-ledger-verify.php`).

Rollback = restore the pre-deploy backup + redeploy the previous code tag. Because
migrations are additive CREATE OR ALTER with empty `down()`, code rollback alone does
not downgrade procedures/columns; the database restore is the rollback mechanism.

## 6. Open gates at deploy time (not closed by deployment)

- P0-02 passkey ceremony: dev synthetic Windows Hello enrollment + step-up recorded (2026-12-30/31); a production HTTPS ceremony remains part of SEAIT UAT sign-off.
- Formal SEAIT UAT sign-off + manual screen-reader audit remain pending (dev synthetic interactive UAT run recorded in `DECISION_REGISTER.md`).
- `[OPEN]` SEAIT policy decisions (see `DECISION_REGISTER.md`) — deploy must not invent them.
- Coverage percentage: reported by CI pcov artifact and gated on 16 critical
  modules by `scripts/coverage-gate.php` (floors at or below CI run 52479893912
  actuals); see `.github/workflows/ci.yml`.
