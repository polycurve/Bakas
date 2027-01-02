<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Excel Gradebook Batch C-3 (Decisions D5/D6/D9): non-graded attendance.
 *
 * Adds summary columns on dbo.enrollments and total_class_hours on
 * dbo.class_sections (stays at 18 tables). Attendance is structurally separate
 * from FormulaEngine, grade_entries.component_scores_json, and
 * grade_entries.grade_content_hash (SEAIT Student Handbook 2026 §7.1.3 & §7.3).
 *
 * Adds 2 caller-facing procedures (+2 EXECUTE grants in
 * 03_grant_application_execute.sql): 18 tables, 30 procedures, 29 procedure
 * grants + 1 sequence UPDATE grant.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
ALTER TABLE dbo.class_sections
    ADD total_class_hours DECIMAL(6,2) NULL;
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE dbo.class_sections
    ADD CONSTRAINT CK_sections_total_class_hours
        CHECK (total_class_hours IS NULL OR total_class_hours > 0);
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE dbo.enrollments
    ADD absent_hours DECIMAL(6,2) NOT NULL CONSTRAINT DF_enrollments_absent_hours DEFAULT (0),
        tardy_absent_hours DECIMAL(6,2) NOT NULL CONSTRAINT DF_enrollments_tardy_absent_hours DEFAULT (0),
        attendance_exemption_status VARCHAR(16) NOT NULL CONSTRAINT DF_enrollments_att_exemption_status DEFAULT ('NONE'),
        attendance_exemption_reason NVARCHAR(500) NULL,
        attendance_exemption_decided_by BIGINT NULL,
        attendance_exemption_decided_at_utc DATETIME2(6) NULL;
SQL);

        DB::statement(<<<'SQL'
ALTER TABLE dbo.enrollments
    ADD CONSTRAINT CK_enrollments_absent_hours CHECK (absent_hours >= 0),
        CONSTRAINT CK_enrollments_tardy_absent_hours CHECK (tardy_absent_hours >= 0),
        CONSTRAINT CK_enrollments_att_exemption_status CHECK (attendance_exemption_status IN ('NONE','REQUESTED','APPROVED','REJECTED')),
        CONSTRAINT FK_enrollments_att_exemption_decider FOREIGN KEY (attendance_exemption_decided_by) REFERENCES dbo.users(user_id);
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveAttendanceSummary
    @actor_user_id BIGINT,
    @section_id BIGINT,
    @update_total_hours BIT = 0,
    @total_class_hours DECIMAL(6,2) = NULL,
    @enrollment_id BIGINT = NULL,
    @absent_hours DECIMAL(6,2) = NULL,
    @tardy_absent_hours DECIMAL(6,2) = NULL
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveAttendanceSummary requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @section_instructor_id BIGINT;
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role NOT IN ('INSTRUCTOR', 'REGISTRAR')
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    SELECT @section_instructor_id = instructor_user_id
    FROM dbo.class_sections WITH (UPDLOCK, HOLDLOCK)
    WHERE section_id = @section_id;

    IF @section_instructor_id IS NULL
    BEGIN
        ;THROW 51302, 'Target class section not found.', 1;
    END;

    IF @actor_role = 'INSTRUCTOR' AND @section_instructor_id <> @actor_user_id
    BEGIN
        ;THROW 51301, 'Instructor is not assigned to this class section.', 1;
    END;

    IF @actor_role = 'REGISTRAR' AND @enrollment_id IS NOT NULL
    BEGIN
        ;THROW 51301, 'Only the assigned instructor may update student attendance totals.', 1;
    END;

    IF @update_total_hours = 0 AND @enrollment_id IS NULL
    BEGIN
        ;THROW 51302, 'No attendance change specified.', 1;
    END;

    IF @update_total_hours = 1
    BEGIN
        IF @total_class_hours IS NOT NULL AND (@total_class_hours <= 0 OR @total_class_hours > 9999.99)
        BEGIN
            ;THROW 51302, 'Total class hours must be greater than 0 and at most 9999.99.', 1;
        END;

        UPDATE dbo.class_sections
        SET total_class_hours = @total_class_hours,
            updated_at_utc = SYSUTCDATETIME()
        WHERE section_id = @section_id;
    END;

    IF @enrollment_id IS NOT NULL
    BEGIN
        IF @absent_hours IS NULL OR @absent_hours < 0 OR @absent_hours > 9999.99
        BEGIN
            ;THROW 51302, 'Absent hours must be between 0 and 9999.99.', 1;
        END;

        IF @tardy_absent_hours IS NULL OR @tardy_absent_hours < 0 OR @tardy_absent_hours > 9999.99
        BEGIN
            ;THROW 51302, 'Tardy-equivalent absent hours must be between 0 and 9999.99.', 1;
        END;

        IF NOT EXISTS (
            SELECT 1
            FROM dbo.enrollments WITH (UPDLOCK, HOLDLOCK)
            WHERE enrollment_id = @enrollment_id AND section_id = @section_id
        )
        BEGIN
            ;THROW 51302, 'Target enrollment not found in this section.', 1;
        END;

        UPDATE dbo.enrollments
        SET absent_hours = @absent_hours,
            tardy_absent_hours = @tardy_absent_hours
        WHERE enrollment_id = @enrollment_id AND section_id = @section_id;
    END;

    DECLARE @v_target_type VARCHAR(40);
    DECLARE @v_target_id NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);

    IF @enrollment_id IS NOT NULL
    BEGIN
        SET @v_target_type = 'enrollments';
        SET @v_target_id = CAST(@enrollment_id AS NVARCHAR(100));
        SET @v_details = N'{"section_id":' + CAST(@section_id AS NVARCHAR(30))
            + N',"absent_hours":"' + CONVERT(NVARCHAR(32), @absent_hours) + N'"'
            + N',"tardy_absent_hours":"' + CONVERT(NVARCHAR(32), @tardy_absent_hours) + N'"}';
    END
    ELSE
    BEGIN
        SET @v_target_type = 'class_sections';
        SET @v_target_id = CAST(@section_id AS NVARCHAR(100));
        SET @v_details = N'{"total_class_hours":'
            + CASE WHEN @total_class_hours IS NULL THEN N'null' ELSE N'"' + CONVERT(NVARCHAR(32), @total_class_hours) + N'"' END
            + N'}';
    END;

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'ATTENDANCE_UPDATED',
        @target_type = @v_target_type,
        @target_id = @v_target_id,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_DecideAttendanceExemption
    @actor_user_id BIGINT,
    @enrollment_id BIGINT,
    @action VARCHAR(16),
    @reason NVARCHAR(500) = NULL,
    @totp_verified_at_utc DATETIME2(6) = NULL
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_DecideAttendanceExemption requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @actor_person_key UNIQUEIDENTIFIER;
    DECLARE @section_id BIGINT;
    DECLARE @instructor_user_id BIGINT;
    DECLARE @instructor_person_key UNIQUEIDENTIFIER;
    DECLARE @college_dean_user_id BIGINT;
    DECLARE @current_status VARCHAR(16);
    DECLARE @clean_reason NVARCHAR(500);
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code,
           @actor_person_key = person_key
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    IF @action IS NULL OR @action NOT IN ('REQUEST', 'APPROVE', 'REJECT')
    BEGIN
        ;THROW 51302, 'Attendance exemption action must be REQUEST, APPROVE, or REJECT.', 1;
    END;

    SET @clean_reason = LTRIM(RTRIM(COALESCE(@reason, N'')));
    IF LEN(@clean_reason) = 0 OR LEN(@clean_reason) > 500
    BEGIN
        ;THROW 51302, 'A reason between 1 and 500 characters is required.', 1;
    END;

    SELECT @section_id = e.section_id,
           @current_status = e.attendance_exemption_status,
           @instructor_user_id = cs.instructor_user_id,
           @college_dean_user_id = cs.college_dean_user_id,
           @instructor_person_key = ins.person_key
    FROM dbo.enrollments AS e WITH (UPDLOCK, HOLDLOCK)
    INNER JOIN dbo.class_sections AS cs ON cs.section_id = e.section_id
    INNER JOIN dbo.users AS ins ON ins.user_id = cs.instructor_user_id
    WHERE e.enrollment_id = @enrollment_id;

    IF @section_id IS NULL
    BEGIN
        ;THROW 51302, 'Target enrollment not found.', 1;
    END;

    DECLARE @v_target NVARCHAR(100) = CAST(@enrollment_id AS NVARCHAR(100));
    DECLARE @v_event_name VARCHAR(64);
    DECLARE @v_new_status VARCHAR(16);
    DECLARE @v_details NVARCHAR(MAX);

    IF @action = 'REQUEST'
    BEGIN
        IF @actor_role <> 'INSTRUCTOR' OR @instructor_user_id <> @actor_user_id
        BEGIN
            ;THROW 51301, 'Only the assigned instructor may request an attendance exemption.', 1;
        END;

        IF @current_status = 'APPROVED'
        BEGIN
            ;THROW 51302, 'This attendance exemption has already been approved.', 1;
        END;

        SET @v_new_status = 'REQUESTED';
        SET @v_event_name = 'ATTENDANCE_EXEMPTION_REQUESTED';

        UPDATE dbo.enrollments
        SET attendance_exemption_status = @v_new_status,
            attendance_exemption_reason = @clean_reason,
            attendance_exemption_decided_by = NULL,
            attendance_exemption_decided_at_utc = NULL
        WHERE enrollment_id = @enrollment_id;
    END
    ELSE
    BEGIN
        IF @actor_role <> 'COLLEGE_DEAN'
        BEGIN
            ;THROW 51301, 'Only the assigned College Dean may decide an attendance exemption.', 1;
        END;

        IF @college_dean_user_id IS NULL OR @college_dean_user_id <> @actor_user_id
        BEGIN
            ;THROW 51301, 'College Dean is not assigned to this class section.', 1;
        END;

        IF @actor_user_id = @instructor_user_id OR @actor_person_key = @instructor_person_key
        BEGIN
            ;THROW 51301, 'Maker-checker violation: requester cannot decide their own attendance exemption.', 1;
        END;

        IF @totp_verified_at_utc IS NULL
        BEGIN
            ;THROW 51302, 'Fresh TOTP verification is required to decide an attendance exemption.', 1;
        END;

        IF @current_status <> 'REQUESTED'
        BEGIN
            ;THROW 51302, 'Only a requested attendance exemption can be decided.', 1;
        END;

        SET @v_new_status = CASE WHEN @action = 'APPROVE' THEN 'APPROVED' ELSE 'REJECTED' END;
        SET @v_event_name = 'ATTENDANCE_EXEMPTION_DECIDED';

        UPDATE dbo.enrollments
        SET attendance_exemption_status = @v_new_status,
            attendance_exemption_reason = @clean_reason,
            attendance_exemption_decided_by = @actor_user_id,
            attendance_exemption_decided_at_utc = @totp_verified_at_utc
        WHERE enrollment_id = @enrollment_id;
    END;

    SET @v_details = N'{"section_id":' + CAST(@section_id AS NVARCHAR(30))
        + N',"action":"' + @action + N'"'
        + N',"previous_status":"' + @current_status + N'"'
        + N',"new_status":"' + @v_new_status + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = @v_event_name,
        @target_type = 'enrollments',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_DecideAttendanceExemption;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveAttendanceSummary;');

        DB::statement(<<<'SQL'
IF OBJECT_ID('dbo.FK_enrollments_att_exemption_decider', 'F') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT FK_enrollments_att_exemption_decider;
IF OBJECT_ID('dbo.CK_enrollments_att_exemption_status', 'C') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT CK_enrollments_att_exemption_status;
IF OBJECT_ID('dbo.CK_enrollments_tardy_absent_hours', 'C') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT CK_enrollments_tardy_absent_hours;
IF OBJECT_ID('dbo.CK_enrollments_absent_hours', 'C') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT CK_enrollments_absent_hours;
IF OBJECT_ID('dbo.DF_enrollments_att_exemption_status', 'D') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT DF_enrollments_att_exemption_status;
IF OBJECT_ID('dbo.DF_enrollments_tardy_absent_hours', 'D') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT DF_enrollments_tardy_absent_hours;
IF OBJECT_ID('dbo.DF_enrollments_absent_hours', 'D') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP CONSTRAINT DF_enrollments_absent_hours;
IF COL_LENGTH('dbo.enrollments', 'attendance_exemption_decided_at_utc') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN attendance_exemption_decided_at_utc;
IF COL_LENGTH('dbo.enrollments', 'attendance_exemption_decided_by') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN attendance_exemption_decided_by;
IF COL_LENGTH('dbo.enrollments', 'attendance_exemption_reason') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN attendance_exemption_reason;
IF COL_LENGTH('dbo.enrollments', 'attendance_exemption_status') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN attendance_exemption_status;
IF COL_LENGTH('dbo.enrollments', 'tardy_absent_hours') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN tardy_absent_hours;
IF COL_LENGTH('dbo.enrollments', 'absent_hours') IS NOT NULL
    ALTER TABLE dbo.enrollments DROP COLUMN absent_hours;

IF OBJECT_ID('dbo.CK_sections_total_class_hours', 'C') IS NOT NULL
    ALTER TABLE dbo.class_sections DROP CONSTRAINT CK_sections_total_class_hours;
IF COL_LENGTH('dbo.class_sections', 'total_class_hours') IS NOT NULL
    ALTER TABLE dbo.class_sections DROP COLUMN total_class_hours;
SQL);
    }
};
