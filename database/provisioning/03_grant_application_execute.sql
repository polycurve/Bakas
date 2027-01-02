-- BAKAS SQL Server provisioning step 3: procedure grant gate.
-- Run per BAKAS database AFTER all required caller-facing procedures exist:
--   sqlcmd -S localhost -E -N -C -d bakas      -i 03_grant_application_execute.sql
--   sqlcmd -S localhost -E -N -C -d bakas_test -i 03_grant_application_execute.sql
--
-- The gate refuses to grant EXECUTE (THROW 51090) if any required procedure body
-- is missing, so the web login never receives a partial procedure boundary. It also
-- revokes EXECUTE on any procedure not in the required list (including stale grants
-- and any accidental grant on dbo.usp_AppendLedgerEvent, which must never be
-- granted directly to bakas_application_role).
-- dbo.usp_AppendLedgerEvent is intentionally NOT in this list and must never be
-- granted directly to bakas_application_role.
-- The runtime role also receives UPDATE on dbo.seq_grade_slip_id (SlipService
-- allocates grade-slip IDs with SELECT NEXT VALUE FOR before calling
-- usp_IssueGradeSlip) -- the only non-procedure grant.

SET NOCOUNT ON;

DECLARE @RequiredProcedures TABLE (procedure_name SYSNAME NOT NULL PRIMARY KEY);
INSERT INTO @RequiredProcedures(procedure_name) VALUES
('usp_ProvisionUser'), ('usp_UpdateUserAccount'),
('usp_SetUserTwoFactorSecret'), ('usp_ConfirmUserTwoFactor'),
('usp_ConsumeTotpStep'), ('usp_DisableUserTwoFactor'), ('usp_ResetUserMfa'),
('usp_ReplaceRecoveryCodes'), ('usp_UpdatePasswordHash'), ('usp_UpdateLastLogin'),
('usp_SaveAcademicDepartment'), ('usp_SaveAcademicTerm'), ('usp_SaveSubject'),
('usp_SaveClassSection'), ('usp_SaveEnrollment'), ('usp_SaveGradeFormula'),
('usp_SaveGradeDraft'), ('usp_SubmitGradeSheet'),
('usp_CreateGradeChangeRequest'), ('usp_RecordGradeChangeDecision'),
('usp_ApplyApprovedGradeChange'), ('usp_IssueGradeSlip'), ('usp_RevokeGradeSlip'),
('usp_CreateGradeConcernTicket'), ('usp_UpdateGradeConcernTicket'), ('usp_AppendAuditLog'),
('usp_MarkNotificationsRead'), ('usp_SaveAttendanceSummary'), ('usp_DecideAttendanceExemption');

IF EXISTS (
    SELECT 1 FROM @RequiredProcedures AS p
    WHERE OBJECT_ID(N'dbo.' + p.procedure_name, N'P') IS NULL
)
BEGIN
    ;THROW 51090, 'Do not grant application EXECUTE: required procedure bodies are missing.', 1;
END;

DECLARE @ProcedureName SYSNAME, @GrantSql NVARCHAR(MAX);
DECLARE procedure_grant_cursor CURSOR LOCAL FAST_FORWARD FOR
    SELECT procedure_name FROM @RequiredProcedures ORDER BY procedure_name;
OPEN procedure_grant_cursor;
FETCH NEXT FROM procedure_grant_cursor INTO @ProcedureName;
WHILE @@FETCH_STATUS = 0
BEGIN
    SET @GrantSql = N'GRANT EXECUTE ON OBJECT::[dbo].' + QUOTENAME(@ProcedureName)
                  + N' TO [bakas_application_role];';
    EXEC sys.sp_executesql @GrantSql;
    FETCH NEXT FROM procedure_grant_cursor INTO @ProcedureName;
END;
CLOSE procedure_grant_cursor;
DEALLOCATE procedure_grant_cursor;
GO

-- Revoke stale EXECUTE grants: only the required caller-facing procedures above
-- may be executable by the application role. This removes any leftover grant
-- (for example a mistakenly granted dbo.usp_AppendLedgerEvent) and keeps the
-- boundary at exactly 29 granted procedures.
SET NOCOUNT ON;

DECLARE @RequiredProcedureNames TABLE (procedure_name SYSNAME NOT NULL PRIMARY KEY);
INSERT INTO @RequiredProcedureNames(procedure_name) VALUES
('usp_ProvisionUser'), ('usp_UpdateUserAccount'),
('usp_SetUserTwoFactorSecret'), ('usp_ConfirmUserTwoFactor'),
('usp_ConsumeTotpStep'), ('usp_DisableUserTwoFactor'), ('usp_ResetUserMfa'),
('usp_ReplaceRecoveryCodes'), ('usp_UpdatePasswordHash'), ('usp_UpdateLastLogin'),
('usp_SaveAcademicDepartment'), ('usp_SaveAcademicTerm'), ('usp_SaveSubject'),
('usp_SaveClassSection'), ('usp_SaveEnrollment'), ('usp_SaveGradeFormula'),
('usp_SaveGradeDraft'), ('usp_SubmitGradeSheet'),
('usp_CreateGradeChangeRequest'), ('usp_RecordGradeChangeDecision'),
('usp_ApplyApprovedGradeChange'), ('usp_IssueGradeSlip'), ('usp_RevokeGradeSlip'),
('usp_CreateGradeConcernTicket'), ('usp_UpdateGradeConcernTicket'), ('usp_AppendAuditLog'),
('usp_MarkNotificationsRead'), ('usp_SaveAttendanceSummary'), ('usp_DecideAttendanceExemption');

DECLARE @StaleGrants TABLE (
    schema_name SYSNAME NOT NULL,
    procedure_name SYSNAME NOT NULL,
    PRIMARY KEY (schema_name, procedure_name)
);

INSERT INTO @StaleGrants (schema_name, procedure_name)
SELECT DISTINCT s.name, o.name
FROM sys.database_permissions AS p
INNER JOIN sys.objects AS o ON o.object_id = p.major_id
INNER JOIN sys.schemas AS s ON s.schema_id = o.schema_id
INNER JOIN sys.database_principals AS pr ON pr.principal_id = p.grantee_principal_id
WHERE pr.name = N'bakas_application_role'
  AND p.class = 1
  AND p.permission_name = N'EXECUTE'
  AND p.state IN ('G', 'W')
  AND o.type = 'P'
  AND NOT EXISTS (
      SELECT 1 FROM @RequiredProcedureNames AS rp WHERE rp.procedure_name = o.name
  );

DECLARE @StaleSchema SYSNAME, @StaleProcedure SYSNAME, @RevokeSql NVARCHAR(MAX);
DECLARE stale_grant_cursor CURSOR LOCAL FAST_FORWARD FOR
    SELECT schema_name, procedure_name FROM @StaleGrants ORDER BY schema_name, procedure_name;
OPEN stale_grant_cursor;
FETCH NEXT FROM stale_grant_cursor INTO @StaleSchema, @StaleProcedure;
WHILE @@FETCH_STATUS = 0
BEGIN
    SET @RevokeSql = N'REVOKE EXECUTE ON OBJECT::' + QUOTENAME(@StaleSchema) + N'.' + QUOTENAME(@StaleProcedure)
                  + N' FROM [bakas_application_role];';
    EXEC sys.sp_executesql @RevokeSql;
    FETCH NEXT FROM stale_grant_cursor INTO @StaleSchema, @StaleProcedure;
END;
CLOSE stale_grant_cursor;
DEALLOCATE stale_grant_cursor;
GO

-- Grade-slip ID allocation: SlipService issues
-- SELECT NEXT VALUE FOR dbo.seq_grade_slip_id before calling usp_IssueGradeSlip.
-- SQL Server requires UPDATE on the sequence object for NEXT VALUE FOR (EXECUTE
-- on the procedure is not sufficient). This is the only non-procedure grant for
-- the runtime role and must stay paired with the sequence created by the
-- 2026_12_24_160002_create_grade_slip_id_sequence migration.
SET NOCOUNT ON;

IF OBJECT_ID(N'dbo.seq_grade_slip_id', N'SO') IS NULL
BEGIN
    ;THROW 51091, 'Do not grant sequence UPDATE: dbo.seq_grade_slip_id is missing.', 1;
END;

GRANT UPDATE ON OBJECT::[dbo].seq_grade_slip_id TO [bakas_application_role];
GO
