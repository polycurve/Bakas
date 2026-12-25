# BAKAS — Disposable Database Drill (Stage 10)

Date: 2026-12-25. Executed against SQL Server 2025 Developer on `localhost` (Windows auth for
provisioning, SQL logins for application/migration traffic).

Purpose: prove that a brand-new empty SQL Server database can be created, migrated with the
deployment (migration) login, provisioned with least-privilege table permissions and the
26-procedure EXECUTE gate, rolled back to an empty schema, re-migrated, and that the complete
synthetic academic-term lifecycle passes on it.

## Result

**PASS.** Disposable database `bakas_drill` created, drilled, and dropped.

### Commands and actual output

| Step | Command | Exit | Observed output |
|---|---|---|---|
| Create empty DB | `sqlcmd -S localhost -E -N -C -d master -b -Q "CREATE DATABASE [bakas_drill]"` | 0 | — |
| Bootstrap migration principal | `CREATE USER [bakas_migration] FOR LOGIN [bakas_migration_login]; ALTER ROLE [db_owner] ADD MEMBER [bakas_migration];` in `bakas_drill` | 0 | Required before first migrate: `02_configure_database.sql` grants on tables that only exist after migrations, and the migration login needs a DB user first. |
| Run all migrations on empty DB | `$env:DB_DATABASE='bakas_drill'; php artisan migrate --env=migration --force` | 0 | All 20 migrations DONE (16 tables, base procedures, `passkeys`, user-account procedures, academic/grade procedures). |
| Verify schema | `SELECT COUNT(*) FROM sys.tables / sys.procedures / dbo.migrations` | — | **tables=18, procedures=27, migrations=20** |
| Provision DB principals/table grants | `sqlcmd -S localhost -E -N -C -d bakas_drill -b -i database\provisioning\02_configure_database.sql` | 0 | — |
| Procedure grant gate | `sqlcmd -S localhost -E -N -C -d bakas_drill -b -i database\provisioning\03_grant_application_execute.sql` | 0 | — |
| Verify grants | `sys.database_permissions` for `bakas_application_role` | — | **execute_grants=26, procs_with_app_grant=26, usp_AppendLedgerEvent granted=0** |
| Runtime SELECT (least privilege) | `sqlcmd -U bakas_app_login ... -d bakas_drill -Q "SELECT COUNT(*) FROM dbo.users;"` | 0 | `0` (allowed) |
| Runtime direct UPDATE | `UPDATE dbo.ledger_head SET last_sequence = 0 WHERE head_id = 1` | non-zero | `Msg 229 ... UPDATE permission was denied on the object 'ledger_head'` |
| Runtime direct DELETE | `DELETE FROM dbo.users` | non-zero | `Msg 229 ... DELETE permission was denied on the object 'users'` |
| Runtime internal procedure | `EXEC dbo.usp_AppendLedgerEvent @x=1` | non-zero | `Msg 229 ... EXECUTE permission was denied on the object 'usp_AppendLedgerEvent'` |
| Roll back all migrations | `$env:DB_DATABASE='bakas_drill'; php artisan migrate:rollback --env=migration --force` | 0 | All migrations rolled back. |
| Verify rollback | `COUNT(*) sys.tables / sys.procedures` | — | **tables=1 (migrations table only), procedures=0** |
| Re-migrate + reprovision | `php artisan migrate --env=migration --force`; `02`; `03` | 0 / 0 / 0 | — |
| Verify re-migrate | same counts query | — | **tables=18, procedures=27, execute_grants=26** |
| Full lifecycle UAT on disposable DB | `$env:DB_DATABASE='bakas_drill'; vendor/bin/phpunit --filter=EndToEndWorkflowTest` | 0 | **1 test passed, 86 assertions** (fresh migrate per test via `DatabaseMigrations`). |
| Drop disposable DB | `ALTER DATABASE [bakas_drill] SET SINGLE_USER WITH ROLLBACK IMMEDIATE; DROP DATABASE [bakas_drill];` | 0 | `bakas_drill dropped` |

### Notes

- The accidental first attempt (migrating before creating the database user) failed with
  `Login failed for user 'bakas_migration_login'` because the login had no principal in
  `bakas_drill`; the bootstrap step above resolves this for fresh databases and is documented in
  `SETUP_GUIDE.md`.
- The UAT test leaves the disposable database in rolled-back state (`DatabaseMigrations` rolls
  back on teardown); the database was dropped immediately afterwards.
- No synthetic seed data remains anywhere: the drill data lived only in `bakas_drill`.
- Backup encryption + `RESTORE VERIFYONLY WITH CHECKSUM` + disposable restore drill were
  executed separately and recorded in `BACKUP_RESTORE_DRILL.md`.
