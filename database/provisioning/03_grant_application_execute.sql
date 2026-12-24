-- BAKAS SQL Server provisioning step 3: procedure grant gate.
-- Run per BAKAS database AFTER all required caller-facing procedures exist:
--   sqlcmd -S localhost -E -N -C -d bakas      -i 03_grant_application_execute.sql
--   sqlcmd -S localhost -E -N -C -d bakas_test -i 03_grant_application_execute.sql
--
-- The gate refuses to grant EXECUTE (THROW 51090) if any required procedure body
-- is missing, so the web login never receives a partial procedure boundary.
-- dbo.usp_AppendLedgerEvent is intentionally NOT in this list and must never be
-- granted directly to bakas_application_role.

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
('usp_CreateGradeConcernTicket'), ('usp_UpdateGradeConcernTicket'), ('usp_AppendAuditLog');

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
