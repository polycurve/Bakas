# BAKAS SQL Server provisioning

These scripts prepare the SQL Server login/role boundary described in blueprint
`02_Section_4_Database.md` §4.6.1 and §4.6.5. They are not Laravel migrations
because server logins are instance-level and passwords must never live in the
repository.

## Files

| File | When to run | Purpose |
|---|---|---|
| `01_create_logins.sql` | Once per SQL Server instance | Creates `bakas_app_login` (runtime) and `bakas_migration_login` (deployment, development-only `db_owner`). Passwords come from sqlcmd variables. |
| `02_configure_database.sql` | Per database, after Laravel migrations | Creates database users `bakas_app` / `bakas_migration` and role `bakas_application_role`; grants SELECT on the 15 business tables, GRANTs CRUD on `password_reset_tokens`, DENYs direct INSERT/UPDATE/DELETE on all business tables. |
| `03_grant_application_execute.sql` | Per database, after ALL 26 required caller-facing procedures exist | Procedure grant gate. Throws 51090 without granting anything if any required procedure body is missing. Never grants internal `dbo.usp_AppendLedgerEvent`. |

## Commands (local Windows development)

```powershell
$sqlcmd = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE'

# 1. Server logins (once). Passwords are supplied through environment-variable
#    scripting variables (never argv/-v), must be strong random secrets stored only
#    in the local gitignored .env files, and must never be pasted into the repo or
#    chat. Clear the variables after the script runs.
$env:BAKAS_APP_PASSWORD = '<secret from local secret store>'
$env:BAKAS_MIGRATION_PASSWORD = '<secret from local secret store>'
& $sqlcmd -S localhost -E -N -C -i database/provisioning/01_create_logins.sql
Remove-Item Env:\BAKAS_APP_PASSWORD, Env:\BAKAS_MIGRATION_PASSWORD

# 2. Database principals and table permissions (repeat per database, after migrations)
& $sqlcmd -S localhost -E -N -C -d bakas      -i database/provisioning/02_configure_database.sql
& $sqlcmd -S localhost -E -N -C -d bakas_test -i database/provisioning/02_configure_database.sql

# 3. Procedure grant gate (only after every required procedure exists)
& $sqlcmd -S localhost -E -N -C -d bakas      -i database/provisioning/03_grant_application_execute.sql
& $sqlcmd -S localhost -E -N -C -d bakas_test -i database/provisioning/03_grant_application_execute.sql
```

`-E` uses the developer's Windows administrator auth for provisioning only. Normal
application traffic uses the SQL logins.

## Local env layout (all gitignored)

| File | Used by | DB credentials |
|---|---|---|
| `.env` | Application runtime (`bakas.test`) | `bakas_app_login` (least privilege) |
| `.env.migration` | `php artisan migrate --env=migration` | `bakas_migration_login` (`db_owner`, dev only) |
| `.env.testing` | PHPUnit (SQL Server `bakas_test`) | `bakas_migration_login` + `BAKAS_APP_DB_USERNAME` / `BAKAS_APP_DB_PASSWORD` for permission-boundary tests |

After `migrate:fresh` drops and recreates tables, object-level GRANT/DENY permissions
must be re-applied with `02_configure_database.sql` before permission tests or runtime use.

## Verified boundary (Stage 2, 2026-12-24)

- Runtime role can SELECT all 15 business tables; direct INSERT/UPDATE/DELETE is denied.
- Runtime role cannot execute `dbo.usp_AppendLedgerEvent` (never granted).
- The grant gate throws 51090 while required procedures are still missing.
- `dbo.usp_AppendAuditLog` (once EXECUTE is granted) writes through the `EXECUTE AS OWNER`
  ownership chain despite the table-level DENY.
