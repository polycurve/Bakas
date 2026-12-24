-- BAKAS SQL Server provisioning step 2: database principals and table permissions.
-- Run once per BAKAS database, after step 1 and after migrations created the tables:
--   sqlcmd -S localhost -E -N -C -d bakas      -i 02_configure_database.sql
--   sqlcmd -S localhost -E -N -C -d bakas_test -i 02_configure_database.sql
--
-- Idempotent: safe to run again after migrations are re-applied.
-- Runtime role: SELECT-only on the 15 business tables; direct DML is DENIED.
-- Business mutations happen only through reviewed owner-executed stored procedures.
-- CRUD on framework package tables (password_reset_tokens; passkeys when installed) is allowed.

SET NOCOUNT ON;

IF DATABASE_PRINCIPAL_ID(N'bakas_app') IS NULL
BEGIN
    CREATE USER [bakas_app] FOR LOGIN [bakas_app_login];
END;

IF DATABASE_PRINCIPAL_ID(N'bakas_migration') IS NULL
BEGIN
    CREATE USER [bakas_migration] FOR LOGIN [bakas_migration_login];
END;

IF DATABASE_PRINCIPAL_ID(N'bakas_application_role') IS NULL
BEGIN
    CREATE ROLE [bakas_application_role] AUTHORIZATION dbo;
END;

IF IS_ROLEMEMBER(N'bakas_application_role', N'bakas_app') = 0
BEGIN
    ALTER ROLE [bakas_application_role] ADD MEMBER [bakas_app];
END;

IF IS_ROLEMEMBER(N'db_owner', N'bakas_migration') = 0
BEGIN
    -- Development-only migration owner. Production uses a controlled deployment principal.
    ALTER ROLE [db_owner] ADD MEMBER [bakas_migration];
END;

-- ---------------------------------------------------------------------------
-- Read access only on business tables.
-- ---------------------------------------------------------------------------
GRANT SELECT ON dbo.academic_departments TO [bakas_application_role];
GRANT SELECT ON dbo.users TO [bakas_application_role];
GRANT SELECT ON dbo.academic_terms TO [bakas_application_role];
GRANT SELECT ON dbo.subjects TO [bakas_application_role];
GRANT SELECT ON dbo.class_sections TO [bakas_application_role];
GRANT SELECT ON dbo.enrollments TO [bakas_application_role];
GRANT SELECT ON dbo.grade_formula_versions TO [bakas_application_role];
GRANT SELECT ON dbo.grade_entries TO [bakas_application_role];
GRANT SELECT ON dbo.grade_change_requests TO [bakas_application_role];
GRANT SELECT ON dbo.grade_change_approvals TO [bakas_application_role];
GRANT SELECT ON dbo.grade_slips TO [bakas_application_role];
GRANT SELECT ON dbo.grade_concern_tickets TO [bakas_application_role];
GRANT SELECT ON dbo.grade_ledger TO [bakas_application_role];
GRANT SELECT ON dbo.ledger_head TO [bakas_application_role];
GRANT SELECT ON dbo.audit_logs TO [bakas_application_role];

-- Framework/package-support tables: exactly the pinned framework/package CRUD operations.
-- dbo.password_reset_tokens is used by password reset flows.
-- dbo.passkeys is the laravel/passkeys credential table (18th physical table).
GRANT SELECT, INSERT, UPDATE, DELETE ON dbo.password_reset_tokens TO [bakas_application_role];
GRANT SELECT, INSERT, UPDATE, DELETE ON dbo.passkeys TO [bakas_application_role];

-- ---------------------------------------------------------------------------
-- Direct business-table mutations are denied. Reviewed owner-executed
-- procedures are the sole write boundary; same owner (dbo) and static
-- parameterized SQL keep the ownership chain evaluable.
-- ---------------------------------------------------------------------------
DENY INSERT, UPDATE, DELETE ON dbo.academic_departments TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.users TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.academic_terms TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.subjects TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.class_sections TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.enrollments TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_formula_versions TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_entries TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_change_requests TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_change_approvals TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_slips TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_concern_tickets TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.grade_ledger TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.ledger_head TO [bakas_application_role];
DENY INSERT, UPDATE, DELETE ON dbo.audit_logs TO [bakas_application_role];
GO
