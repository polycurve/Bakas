# BAKAS — Setup and Operations Guide (Offline)

Date: 2026-12-25. Target: Windows/Laragon or any PHP 8.4 + SQL Server host. All commands are
PowerShell unless noted. No command in this guide prints or stores secrets in the repository.

## 1. Prerequisites

| Component | Verified version |
|---|---|
| PHP | 8.4.29 with `sqlsrv` + `pdo_sqlsrv` (`5.14.0+21120` verified locally on Windows; CI pins `5.13.3` because PECL Linux does not publish `5.14.0`) |
| SQL Server | 2025 Developer (17.0.1000.7), Mixed Mode auth, TCP 1433 |
| ODBC | Microsoft ODBC Driver 18 for SQL Server (18.7.1.1) |
| Composer / Node | Composer 2.x; Node 24/npm 11 for the Vite asset build (`npm ci; npm run build`; hand-written CSS, no Tailwind at runtime) |
| Web server | Apache (Laragon) with `DocumentRoot C:/laragon/www/Bakas/public` and host `bakas.test` |

## 2. Install the application

```powershell
cd C:\laragon\www\Bakas
composer install
npm ci
npm run build         # compiles resources/css/app.css + resources/js/app.js into public/build
```

## 3. Create databases and server logins

```powershell
$sqlcmd = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE'
& $sqlcmd -S localhost -E -N -C -d master -b -Q "CREATE DATABASE [bakas]; CREATE DATABASE [bakas_test];"

# Once per SQL Server instance. Passwords come from locally generated secrets kept only in
# gitignored .env files; never commit or paste them. They are passed to sqlcmd through
# environment-variable scripting variables (not argv/-v).
$env:BAKAS_APP_PASSWORD = $appPwd
$env:BAKAS_MIGRATION_PASSWORD = $migPwd
& $sqlcmd -S localhost -E -N -C -i database\provisioning\01_create_logins.sql
Remove-Item Env:\BAKAS_APP_PASSWORD, Env:\BAKAS_MIGRATION_PASSWORD
```

## 4. Local env files (all gitignored via `.env.*`)

Create three files from `.env.example`:

| File | Purpose | DB login |
|---|---|---|
| `.env` | Runtime (`http://bakas.test`) | `bakas_app_login` (least privilege) |
| `.env.migration` | `php artisan migrate --env=migration` | `bakas_migration_login` (dev `db_owner`) |
| `.env.testing` | PHPUnit on `bakas_test` | `bakas_migration_login` + `BAKAS_APP_DB_USERNAME`/`BAKAS_APP_DB_PASSWORD` for boundary tests |

Required non-default values in each file:

- `APP_KEY` — generate with `php artisan key:generate` (once in `.env`; copy to `.env.testing`
  if desired, or generate per file).
- `DB_CONNECTION=sqlsrv`, `DB_HOST=127.0.0.1`, `DB_PORT=1433`, `DB_DATABASE`, `DB_USERNAME`,
  `DB_PASSWORD` (in dev `.env`, `DB_TRUST_SERVER_CERTIFICATE=true` is used for the local
  self-signed cert; production must use a trusted certificate).
- `LEDGER_HMAC_KEY_VERSION=v1`, `LEDGER_HMAC_KEY_V1=<64 hex chars>`
- `SLIP_SIGNING_KEY_VERSION=v1`, `SLIP_SIGNING_KEY_V1=<64 hex chars>` (distinct from ledger key)
- `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` (18-table cap — no session
  or cache tables).

Generate 32-byte keys (never reuse; store in a secret manager in production):

```powershell
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$bytes = New-Object byte[] 32; $rng.GetBytes($bytes)
([BitConverter]::ToString($bytes) -replace '-', '').ToLower()
```

## 5. Migrate an empty database (fresh install or new environment)

Before the first migration on a **brand-new** database, create the migration principal so the
deployment login can connect (step 6 needs tables to exist, so it runs afterwards):

```powershell
& $sqlcmd -S localhost -E -N -C -d bakas -b -Q @"
IF DATABASE_PRINCIPAL_ID(N'bakas_migration') IS NULL CREATE USER [bakas_migration] FOR LOGIN [bakas_migration_login];
IF IS_ROLEMEMBER(N'db_owner', N'bakas_migration') = 0 ALTER ROLE [db_owner] ADD MEMBER [bakas_migration];
"@

$env:DB_DATABASE = 'bakas'
php artisan migrate --env=migration --force
```

This runs 31 migrations: 16 base tables + `passkeys` table (18 physical tables total), 28
stored procedures, `session_epoch` / `proposed_component_scores_json` columns and the
`seq_grade_slip_id` sequence. Verified on a disposable empty database (`DISPOSABLE_DB_DRILL.md`).

## 6. Provision least-privilege permissions and procedure grants

Run per database **after** migrations (idempotent; re-run after `migrate:fresh`):

```powershell
foreach ($db in @('bakas', 'bakas_test')) {
    & $sqlcmd -S localhost -E -N -C -d $db -b -i database\provisioning\02_configure_database.sql
    & $sqlcmd -S localhost -E -N -C -d $db -b -i database\provisioning\03_grant_application_execute.sql
}
```

`02_configure_database.sql` creates users `bakas_app` / `bakas_migration` and role
`bakas_application_role`: SELECT + DENY INSERT/UPDATE/DELETE on the 15 business tables, CRUD on
`password_reset_tokens` and `passkeys`. `03_grant_application_execute.sql` is the 27-procedure
EXECUTE gate (throws 51090 and grants nothing if any required procedure is missing); it never
grants internal `dbo.usp_AppendLedgerEvent`, revokes any stale/non-required EXECUTE grants
(including an accidental appender grant), and adds the sole non-procedure grant: `UPDATE` on
`dbo.seq_grade_slip_id` (grade-slip ID allocation via `SELECT NEXT VALUE FOR`; throws 51091
if the sequence is missing). Re-run the script on every database after migrations.

## 7. Web server vhost

Laragon `C:\laragon\etc\apache2\sites-enabled\bakas.conf` → `ServerName bakas.test`,
`DocumentRoot "C:/laragon/www/Bakas/public"`; add `127.0.0.1 bakas.test` to the hosts file;
restart Apache. Verify:

```powershell
curl.exe -s http://bakas.test/health
# {"status":"ok","app":"BAKAS","database":"ok","time_utc":"..."}
```

### Local WebAuthn/passkey testing (localhost)

WebAuthn needs a secure context **and** a domain relying-party ID. Use
`http://localhost:8000` — not `http://127.0.0.1:8000` (browsers reject an IP-literal RP ID
with *"This is an invalid domain."*). `config/passkeys.php` derives `relying_party_id`
(`localhost`) and `allowed_origins` from `APP_URL`, so temporarily set
`APP_URL=http://localhost:8000` in `.env`, run `php artisan config:clear`, then
`php artisan serve --host=127.0.0.1 --port=8000`. Passkeys are bound to that RP ID;
restore `APP_URL` and clear config after testing.

### Production: cache the configuration (required on Windows/Apache)

```powershell
php artisan config:cache
```

Verified 2026-12-25: without config cache, concurrent requests on
Laragon/Apache-Windows intermittently 500 with `MissingAppKeyException`
(5/60 at 10-way concurrency; suspected concurrent `.env` read contention).
With `config:cache`: 60/60 and 200/200 OK, zero new errors. Run
`php artisan config:clear` before changing env values (keys, DB credentials,
scan command), then re-cache. Local development may run uncached; any
deployed instance must cache. Browser smoke with DOM content assertions on landing,
login and public verification plus optional authenticated dashboard/queue checks (any CI/dev
machine with Chrome; `agent-browser` for authenticated pages):
`powershell -File scripts\browser-smoke.ps1`.

## 8. First administrator account

There is no default account. Provision the first Administrator directly in SQL (one-time
bootstrap), using the migration login and a strong password hash generated by the app:

```powershell
php artisan tinker --execute 'echo Illuminate\Support\Facades\Hash::make("REPLACE_WITH_STRONG_PASSWORD");'
```

Then execute `dbo.usp_ProvisionUser` as the dbo/migration login (it requires an admin actor;
for the very first account the bootstrap may insert the user row directly with
`must_change_password = 1`, `role_code = 'ADMINISTRATOR'`, `is_active = 1`, then use the
Administrator UI to provision all other accounts). After that, all accounts are created by an
Administrator at `/admin/users` with a one-time temporary password and forced first-login
password change.

## 9. Running tests

```powershell
npm run build                       # Vite assets are required for the full suite (asset tests)
php artisan test --compact          # 448 tests / 7067 assertions on bakas_test
vendor\bin\pint --dirty --format agent
composer audit
npm audit
```

Tests use `DatabaseMigrations` (per-test `migrate:fresh` + rollback). After a test run, restore
the test DB with `php artisan migrate --env=migration --force` (with `DB_DATABASE=bakas_test`)
and re-run provisioning `02` + gate `03` before using the test DB again for boundary tests.
`scripts/ci.ps1` automates these steps, fails when `sqlcmd` is missing (discovered through
`SQLCMD_PATH`, `PATH`, or the ODBC Client SDK folders), and runs the browser smoke unless
`-SkipBrowserSmoke` is passed. A GitHub Actions workflow (`.github/workflows/ci.yml`) runs the
same gates against a SQL Server 2022 Linux service container, plus a pinned gitleaks
full-history secret scan (`.gitleaks.toml`), PHPStan level 5 (`phpstan.neon`), and a
per-module line-coverage gate (`scripts/coverage-gate.php` over `coverage.xml`);
coverage source configuration lives in `phpunit.xml` (`<coverage includeUncoveredFiles="true"/>`).
A local coverage number requires Xdebug or PCOV, which this local PHP build does not include.

Synthetic demo data (guarded to `bakas_test` or `BAKAS_DEMO_SEED_ALLOWED_DATABASES`; refuses
production-like environments): see `docs/implementation/DEMO_RUNBOOK.md`
(`php artisan db:seed --env=testing --force`).

## 10. Backup and restore

Recorded drill: `BACKUP_RESTORE_DRILL.md`. Summary:

```sql
-- Once: CREATE MASTER KEY ...; CREATE CERTIFICATE BAKAS_Backup_Cert ...;
BACKUP DATABASE [bakas] TO DISK = N'...\bakas_drill.bak'
  WITH COPY_ONLY, CHECKSUM, COMPRESSION,
       ENCRYPTION (ALGORITHM = AES_256, SERVER CERTIFICATE = [BAKAS_Backup_Cert]);
RESTORE VERIFYONLY FROM DISK = N'...\bakas_drill.bak' WITH CHECKSUM;
RESTORE DATABASE [bakas_restore_drill] FROM DISK = N'...\bakas_drill.bak'
  WITH MOVE ... , RECOVERY;
```

Off-host restore requires exporting the certificate + private key to the target server; this
was **not** executed locally (see `DECISION_REGISTER.md` item 46).

## 11. Rollback and key rotation notes

- `php artisan migrate:rollback --env=migration --force` drops all tables and procedures (keeps
  the `migrations` table). Verified on the disposable DB. Never roll back a live academic DB
  without a verified backup.
- Ledger HMAC and slip signing keys are versioned (`v1` + optional `v2`). Rotation: configure
  `LEDGER_HMAC_KEY_V2` / `SLIP_SIGNING_KEY_V2`, update `LEDGER_HMAC_KEY_VERSION` /
  `SLIP_SIGNING_KEY_VERSION` to `v2`, and keep the old keys configured for verification. Old
  events/slips keep the `key_version` they were written with; removing a key version that
  historical records still reference fails verification closed. Automatic re-signing of old
  records is not implemented; keep old keys for chain/signature verification.
- **Slip-signing key rotation exercise (2027-01-01, dev/test keys only — no production keys
  exist).** Procedure: (1) generate a new 64-hex key (`SLIP_SIGNING_KEY_V2`); (2) keep
  `SLIP_SIGNING_KEY_V1` configured and set `SLIP_SIGNING_KEY_VERSION=v2` (config/clear as needed);
  (3) verify pre-rotation slips still verify via their recorded `signing_key_version` (`v1`);
  (4) issue a new slip — it is signed with `v2` and verifies; (5) optionally retire `v1` only
  after no retained slips reference it (removal makes old slips fail closed as `Invalid`).
  Result on dev `bakas`: slip 1 (`v1`, REVOKED) verified `revoked` before and after in-memory
  rotation with v1 retained; with v1 removed it returned `invalid` (fail-closed); a new slip
  issued under `v2` in a rolled-back transaction had `signing_key_version=v2` and verified
  `valid`; rollback restored slip/ledger counts and ledger head. Automated coverage:
  `KeyRotationTest` (v1/v2 slip verification + fail-closed key removal).

## 12. Environment variable reference

| Variable | Notes |
|---|---|
| `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | Standard Laravel; `APP_DEBUG=false` outside dev |
| `DB_CONNECTION=sqlsrv`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | SQL Server connection |
| `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE` | `false` in production; `true` only local dev |
| `LEDGER_HMAC_KEY_VERSION`, `LEDGER_HMAC_KEY_V1`, `LEDGER_HMAC_KEY_V2` | Ledger HMAC (64 hex each); outside SQL Server; v2 optional during rotation |
| `SLIP_SIGNING_KEY_VERSION`, `SLIP_SIGNING_KEY_V1`, `SLIP_SIGNING_KEY_V2` | Slip signature HMAC (64 hex each); distinct key; v2 optional during rotation |
| `TRUSTED_PROXIES` | Comma-separated proxy IPs/CIDRs (or `*`); empty by default — never trust `X-Forwarded-*` from untrusted clients |
| `BAKAS_DEMO_SEED_ALLOWED_DATABASES` | Optional comma-separated allowlist for the synthetic demo seeder beyond `bakas_test`; never production-like |
| `BAKAS_APP_DB_USERNAME`, `BAKAS_APP_DB_PASSWORD` | Test-only runtime login for permission boundary tests |
| `APP_DEBUG=false`, `LOG_LEVEL=warning` | Safe defaults in `.env.example` |
| `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` | Required (18-table cap) |
| `MAIL_MAILER` | Password reset uses the Laravel password broker; configure a real mailer or deliver reset links via the configured channel |
| `BAKAS_*` config in `config/bakas.php` | Session 30-min idle / 8h staff / 12h student absolute, password min 15 (Argon2id default), TOTP window, login throttle 5/15 min, pending TTL 10 min, recovery codes 8 |
