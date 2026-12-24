-- BAKAS SQL Server provisioning step 1: server logins.
-- Run once per SQL Server instance as a sysadmin (sqlcmd -E or an approved admin login).
-- Passwords are passed as sqlcmd variables and must never be committed.
-- Example:
--   sqlcmd -S localhost -E -N -C -v BakasAppPassword="..." BakasMigrationPassword="..." -i 01_create_logins.sql
--
-- bakas_app_login     : runtime application login (least privilege; no db_owner/db_ddladmin/sysadmin)
-- bakas_migration_login: deployment/migration login (db_owner in development only)

IF SUSER_ID(N'bakas_app_login') IS NULL
BEGIN
    CREATE LOGIN [bakas_app_login]
    WITH PASSWORD = N'$(BakasAppPassword)',
         CHECK_POLICY = ON,
         CHECK_EXPIRATION = ON;
END;
GO

IF SUSER_ID(N'bakas_migration_login') IS NULL
BEGIN
    CREATE LOGIN [bakas_migration_login]
    WITH PASSWORD = N'$(BakasMigrationPassword)',
         CHECK_POLICY = ON,
         CHECK_EXPIRATION = ON;
END;
GO
