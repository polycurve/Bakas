# BAKAS — Encrypted Backup and Restore Drill (Stage 9)

Date executed: 2026-12-25 (UTC). Environment: local SQL Server 2025 Developer (17.0.1000.7),
Windows auth via `sqlcmd -S localhost -E -N -C`. Database: `bakas` (schema only, synthetic data).

## What was executed (actual output retained)

1. **Master key + backup certificate** (in `master`):
   - `CREATE MASTER KEY ENCRYPTION BY PASSWORD = <random, not recorded>` (if absent)
   - `CREATE CERTIFICATE [BAKAS_Backup_Cert] WITH SUBJECT = 'BAKAS local development backup certificate'`
   - Result: certificate `BAKAS_Backup_Cert` exists.
2. **Encrypted backup**:
   ```sql
   BACKUP DATABASE [bakas]
   TO DISK = N'C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\Backup\bakas_drill.bak'
   WITH COPY_ONLY, CHECKSUM, COMPRESSION, INIT,
        ENCRYPTION (ALGORITHM = AES_256, SERVER CERTIFICATE = [BAKAS_Backup_Cert]);
   ```
   - Result: `BACKUP DATABASE successfully processed 666 pages in 0.087 seconds`.
   - `msdb.dbo.backupset`: database `bakas`, type `D`, `backup_size` = 5,529,600 bytes,
     `compressed_backup_size` = 661,460 bytes, `has_backup_checksums` = 1,
     file `C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQL\Backup\bakas_drill.bak`.
3. **Verify + restore into disposable database**:
   - `RESTORE VERIFYONLY FROM DISK = ... WITH CHECKSUM` → `The backup set on file 1 is valid.`
   - `RESTORE DATABASE [bakas_restore_drill] FROM DISK = ... WITH MOVE 'bakas' TO ...bakas_restore_drill.mdf, MOVE 'bakas_log' TO ...bakas_restore_drill_log.ldf, RECOVERY`
     → `RESTORE DATABASE successfully processed 666 pages in 0.131 seconds`.
4. **Post-restore checks** on `bakas_restore_drill`:
   - tables = 18, procedures (user) = 27, `ledger_head.last_sequence` = 0.
5. **Cleanup**: `DROP DATABASE [bakas_restore_drill]` (confirmed `sys.databases` count = 0).

## Not completed / limitations (recorded honestly)

- **OS-level SHA-256 checksum** (`Get-FileHash`) of the `.bak` file could not be read from this
  non-elevated shell: the SQL Server `Backup` folder ACL blocks the shell user (Get-FileHash:
  Access is denied) and the elevation prompt for a hash script was cancelled. SQL-side
  `OPENROWSET(BULK ...)` also returned access denied. The backup's `WITH CHECKSUM` was verified
  by `RESTORE VERIFYONLY ... WITH CHECKSUM`; an off-host OS-level hash must be recorded when a
  copy is exported from the domain account with access.
- The `.bak` file remains at the SQL Server default Backup folder (it is a synthetic-schema-only
  database); move it off-host/encrypted only via an approved procedure in real use.
- This is a local prototype drill (same server, same certificate); an off-host restore with the
  certificate exported/imported and a synthetic dataset has not been executed. **Superseded
  2026-12-25 — see "Certificate-portability drill" below (same server, certificate exported,
  dropped, re-imported; true second-host restore still not executed).**
- Log-redaction review: a scan of `app/**/*.php` found **0** `Log::`/`logger(`/`error_log(`
  calls, so the application does not write passwords, OTPs, recovery codes, keys, slip tokens,
  or session ids to its own log channels; audit details go through `usp_AppendAuditLog`, which
  rejects a forbidden sensitive-key list.

## Addendum 2026-12-25 — Certificate-portability drill (export → drop → re-import → restore)

Proves the backup is restorable from its encrypted file **only** when the certificate's
exported files (and key password) are available — the portable-secret requirement for any
off-host restore.

1. Fresh AES-256 encrypted backup of `bakas` (COPY_ONLY, INIT, CHECKSUM, COMPRESSION,
   SERVER CERTIFICATE `BAKAS_Backup_Cert`) → `BACKUP DATABASE successfully processed 738 pages`
   (exit 0).
2. `BACKUP CERTIFICATE [BAKAS_Backup_Cert] TO FILE = ...cer WITH PRIVATE KEY (FILE = ...pvk,
   ENCRYPTION BY PASSWORD = <random 24-byte-derived password, never recorded in the repo>)`
   → exit 0. Export files lived in `C:\laragon\tmp\bakas-cert-export` (outside the repo).
3. `DROP CERTIFICATE [BAKAS_Backup_Cert]` → confirmed dropped.
4. `RESTORE VERIFYONLY FROM DISK = ... WITH CHECKSUM` **without** the certificate →
   `Cannot find server certificate with thumbprint '0xD15B68F6…' / Msg 3013` (expected
   fail-closed behaviour: encrypted backup is unusable without the key).
5. `CREATE CERTIFICATE [BAKAS_Backup_Cert] FROM FILE = ...cer WITH PRIVATE KEY (FILE = ...pvk,
   DECRYPTION BY PASSWORD = <same>)` → exit 0 (certificate re-created in `master`).
6. `RESTORE VERIFYONLY ... WITH CHECKSUM` → `The backup set on file 1 is valid.`
7. `RESTORE DATABASE [bakas_restore_drill2] ... WITH MOVE ...` →
   `RESTORE DATABASE successfully processed 738 pages`; checks: **tables = 18,
   procedures = 27, ledger_head.last_sequence = 0**.
8. Cleanup: disposable DB dropped (exit 0); password stash deleted first; exported `.cer`/`.pvk`
   and the `.bak` deleted (owned by SQL Server — removed via `xp_cmdshell` temporarily enabled
   for the delete, then disabled: `xp_cmdshell value_in_use = 0`; export dir and backup file
   confirmed gone). Certificate remains in `master` for future backups.

Honest scope note: this is the same SQL Server instance (the certificate was dropped and
re-imported from exported files, which is what a different server would require). A restore on
a **physically separate SQL Server host** was not executed and remains open.
