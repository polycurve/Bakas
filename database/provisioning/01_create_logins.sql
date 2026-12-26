-- BAKAS SQL Server provisioning step 1: server logins.
-- Run once per SQL Server instance as a sysadmin (sqlcmd -E or an approved admin login).
-- Passwords are supplied through sqlcmd environment-variable scripting variables
-- (never via command-line arguments / -v, which would expose them in process argv):
--   $env:BAKAS_APP_PASSWORD = '<secret from secret store>'
--   $env:BAKAS_MIGRATION_PASSWORD = '<secret from secret store>'
--   sqlcmd -S localhost -E -N -C -i 01_create_logins.sql
-- Clear the environment variables afterwards. Never commit real passwords.
--
-- bakas_app_login     : runtime application login (least privilege; no db_owner/db_ddladmin/sysadmin)
-- bakas_migration_login: deployment/migration login (db_owner in development only)

IF SUSER_ID(N'bakas_app_login') IS NULL
BEGIN
    CREATE LOGIN [bakas_app_login]
    WITH PASSWORD = N'$(BAKAS_APP_PASSWORD)',
         CHECK_POLICY = ON,
         CHECK_EXPIRATION = ON;
END;
GO

IF SUSER_ID(N'bakas_migration_login') IS NULL
BEGIN
    CREATE LOGIN [bakas_migration_login]
    WITH PASSWORD = N'$(BAKAS_MIGRATION_PASSWORD)',
         CHECK_POLICY = ON,
         CHECK_EXPIRATION = ON;
END;
GO
