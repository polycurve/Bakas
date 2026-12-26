# BAKAS Synthetic Demo Runbook

Date: 2026-12-26. Audience: developers/reviewers demonstrating BAKAS locally with
synthetic data only. Never point this seeder at real school records or a production-like
database.

## Safety guards

`DatabaseSeeder` refuses to run unless **all** of these hold:

1. The application environment is not production-like (`production`, `prod`, `staging`,
   `live`).
2. The connected database is `bakas_test`, **or** its exact name is listed in the
   `BAKAS_DEMO_SEED_ALLOWED_DATABASES` environment variable (comma-separated allowlist).
3. The database name does not contain `prod`.
4. `LEDGER_HMAC_KEY_V1` and `SLIP_SIGNING_KEY_V1` are configured with at least 32
   characters each.

The seeder is idempotent: re-running it never duplicates users, departments, terms,
subjects, sections, enrollments, formulas, grade entries, ledger events, or slips.

## 1. Prepare the disposable test database

From `C:\laragon\www\Bakas` (local Laragon/SQL Server setup):

```powershell
$env:DB_DATABASE = 'bakas_test'
php artisan migrate --env=migration --force
Remove-Item Env:\DB_DATABASE

$sqlcmd = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE'
& $sqlcmd -S localhost -E -N -C -d bakas_test -b -i database\provisioning\02_configure_database.sql
& $sqlcmd -S localhost -E -N -C -d bakas_test -b -i database\provisioning\03_grant_application_execute.sql
```

Build the production frontend assets once if `public/build` is absent: `npm ci; npm run build`.

## 2. Seed the synthetic demo dataset

```powershell
php artisan db:seed --env=testing --force
```

The seeder prints the demo accounts, the synthetic staff TOTP secret, and (on the first
run only) a one-time grade-slip verification URL. A token is never stored, so if the URL
is lost, issue a fresh slip from the Registrar UI (the previous VALID slip becomes
SUPERSEDED).

### Demo dataset

- 2 departments (`DEMO-IT`, `DEMO-CS`), 1 active term (`2026-2027-1S`), 2 subjects
  (`IT101`, `CS101`), 2 sections (`DEMO-IT-1A`, `DEMO-CS-1A`), 3 enrollments, 2 active
  formula versions.
- `DEMO-IT-1A`: 2 SUBMITTED grades sealed through the real attestation + TOTP service
  and `GRADE_SUBMITTED` ledger events (89.0 → 1.9; 92.0 → 1.4).
- `DEMO-CS-1A`: 1 DRAFT grade (80.0) for the demo student — never shown on the student
  portal.
- 1 VALID grade slip for `demo-student@bakas.test` (adds a `SLIP_ISSUED` ledger event).

### Synthetic demo accounts

All accounts use the synthetic password `Demo-Pass-2026!`. Staff accounts require a
fresh 6-digit TOTP code; the synthetic demo secret is `JBSWY3DPEHPK3PXP` (never use this
secret or password outside a synthetic allowlisted demo database).

| Role | Email |
|---|---|
| Administrator | `demo-admin@bakas.test` |
| Registrar | `demo-registrar@bakas.test` |
| Instructor | `demo-instructor@bakas.test` |
| Program Head | `demo-ph@bakas.test` |
| College Dean | `demo-dean@bakas.test` |
| VPAA | `demo-vpaa@bakas.test` |
| Auditor | `demo-auditor@bakas.test` |
| Student | `demo-student@bakas.test` |

## 3. Run the app against the demo database

The dev `.env` points at `bakas`; override the database for this temporary server
(runtime login `bakas_app_login` has the test-database role after step 1):

```powershell
$env:DB_DATABASE = 'bakas_test'
$env:APP_URL = 'http://127.0.0.1:8123'
php artisan serve --host=127.0.0.1 --port=8123
```

Open `http://127.0.0.1:8123/login` (leave the server terminal running; stop it with
Ctrl+C when finished and clear the two environment variables).

## 4. Walkthrough per role

1. **Student** (`demo-student@bakas.test`, password only): dashboard shows the submitted
   `IT101` grade (1.9) and the VALID slip; `My grades` excludes the `CS101` draft.
2. **Instructor** (`demo-instructor@bakas.test` + TOTP): `My sections` → `DEMO-CS-1A`
   gradebook shows the editable DRAFT; `DEMO-IT-1A` shows locked SUBMITTED entries;
   `Review and submit grade sheet` shows the separate attestation review screen.
3. **Registrar** (`demo-registrar@bakas.test` + TOTP): `Grade slips` lists the VALID
   slip; issuing a new slip supersedes the old one and downloads a fresh PDF with QR +
   one-time verification link.
4. **Program Head / College Dean / VPAA** dashboards and queues render scoped views
   (empty until correction requests exist; the seeder does not create requests).
5. **Auditor** (`demo-auditor@bakas.test` + TOTP): `Ledger verify` reports a valid chain
   and clean reconciliation; `Security events` shows redacted audit metadata.
6. **Administrator** (`demo-admin@bakas.test` + TOTP): user list/search shows synthetic
   accounts; no grade data appears.

## 5. Verify the grade slip

- Open the verification URL printed in step 2 (or scan the QR on a freshly issued slip
  PDF). The public page shows **Valid** and never displays names, student numbers, or
  grades.
- On the compare form, enter `IT101 1.9` → **Match**; enter `IT101 1.0` → **No match**.

## 6. Tamper demo (synthetic `bakas_test` only)

Sign in as Auditor (or Registrar) and open `Ledger verify`.

1. **Tamper the current grade row** (chain stays valid, reconciliation flags the entry):
   ```powershell
   & $sqlcmd -S localhost -E -N -C -d bakas_test -Q "UPDATE dbo.grade_entries SET seait_grade = 1.0 WHERE grade_entry_id = (SELECT TOP 1 ge.grade_entry_id FROM dbo.grade_entries ge JOIN dbo.enrollments e ON e.enrollment_id = ge.enrollment_id JOIN dbo.class_sections s ON s.section_id = e.section_id WHERE s.section_code = 'DEMO-IT-1A' AND ge.entry_state = 'SUBMITTED' ORDER BY ge.grade_entry_id);"
   ```
   Reload `Ledger verify`: the chain remains valid, but current-grade reconciliation
   reports a mismatch for that grade entry. The page never auto-repairs data.
2. **Tamper the ledger hash** (chain becomes invalid):
   ```powershell
   & $sqlcmd -S localhost -E -N -C -d bakas_test -Q "UPDATE dbo.grade_ledger SET entry_hash = CONVERT(BINARY(32), 0x$(('22' * 32)), 1) WHERE sequence_no = 1;"
   ```
   Reload `Ledger verify`: the chain reports **Chain INVALID** with the failing sequence.
3. Reset the disposable database after the demo (stop the server first): re-run step 1
   from a clean state (`migrate:fresh --env=migration --force` with `DB_DATABASE=bakas_test`,
   then provisioning `02`/`03`) so `bakas_test` returns to 18 tables / 27 procedures /
   26 EXECUTE grants with `usp_AppendLedgerEvent` ungranted.
