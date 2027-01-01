<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEAIT Student Handbook 2026 alignment:
 * - §7.3.5: "In no case shall a request to change a grade be accepted two (2) weeks
 *   after the deadline for grade submission" — enforce the deadline + 14 days cap in
 *   usp_SaveClassSection.
 * - §7.3.5(1): "Passing grades, once encoded in the system, can no longer be
 *   downgraded or changed to a failing grade" — cite the handbook in the THROW 51319
 *   message. The stricter block on any numerically worse change to a passing grade
 *   is kept until SEAIT confirms the relaxation.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveClassSection
    @actor_user_id BIGINT,
    @term_id BIGINT,
    @subject_id BIGINT,
    @department_id BIGINT,
    @section_code NVARCHAR(40),
    @instructor_user_id BIGINT,
    @grade_submission_deadline_utc DATETIME2(6),
    @late_change_cutoff_utc DATETIME2(6),
    @section_status VARCHAR(16),
    @program_head_user_id BIGINT = NULL,
    @college_dean_user_id BIGINT = NULL,
    @section_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveClassSection requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'REGISTRAR'
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    IF @late_change_cutoff_utc < @grade_submission_deadline_utc
    BEGIN
        ;THROW 51302, 'Late change cutoff must be on or after the grade submission deadline.', 1;
    END;

    IF @late_change_cutoff_utc > DATEADD(DAY, 14, @grade_submission_deadline_utc)
    BEGIN
        ;THROW 51302, N'Late change cutoff may not exceed 14 days after the grade submission deadline (SEAIT Student Handbook 2026 §7.3.5).', 1;
    END;

    IF @section_status NOT IN ('DRAFT','OPEN','LOCKED','CLOSED')
    BEGIN
        ;THROW 51302, 'Section status must be DRAFT, OPEN, LOCKED or CLOSED.', 1;
    END;

    IF @section_id IS NULL
    BEGIN
        INSERT INTO dbo.class_sections (
            term_id,
            subject_id,
            department_id,
            section_code,
            instructor_user_id,
            program_head_user_id,
            college_dean_user_id,
            grade_submission_deadline_utc,
            late_change_cutoff_utc,
            section_status,
            created_by
        )
        VALUES (
            @term_id,
            @subject_id,
            @department_id,
            @section_code,
            @instructor_user_id,
            @program_head_user_id,
            @college_dean_user_id,
            @grade_submission_deadline_utc,
            @late_change_cutoff_utc,
            @section_status,
            @actor_user_id
        );

        SET @section_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.class_sections
        SET term_id = @term_id,
            subject_id = @subject_id,
            department_id = @department_id,
            section_code = @section_code,
            instructor_user_id = @instructor_user_id,
            program_head_user_id = @program_head_user_id,
            college_dean_user_id = @college_dean_user_id,
            grade_submission_deadline_utc = @grade_submission_deadline_utc,
            late_change_cutoff_utc = @late_change_cutoff_utc,
            section_status = @section_status
        WHERE section_id = @section_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@section_id AS NVARCHAR(100));
    SET @v_details = N'{"section_code":"' + @section_code + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'SECTION_SAVED',
        @target_type = 'class_sections',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_CreateGradeChangeRequest
    @actor_user_id BIGINT,
    @grade_entry_id BIGINT,
    @proposed_mark_type VARCHAR(12),
    @reason_code VARCHAR(30),
    @reason_text NVARCHAR(2000),
    @proposed_percentage_raw DECIMAL(12,8) = NULL,
    @proposed_percentage_normalized DECIMAL(5,1) = NULL,
    @proposed_grade DECIMAL(2,1) = NULL,
    @evidence_reference NVARCHAR(500) = NULL,
    @proposed_component_scores_json NVARCHAR(MAX) = NULL,
    @change_request_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_CreateGradeChangeRequest requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @section_instructor BIGINT;
    DECLARE @entry_state VARCHAR(18);
    DECLARE @old_mark_type VARCHAR(12);
    DECLARE @old_percentage_raw DECIMAL(12,8);
    DECLARE @old_percentage_normalized DECIMAL(5,1);
    DECLARE @old_grade DECIMAL(2,1);
    DECLARE @old_row_version BINARY(8);
    DECLARE @deadline DATETIME2(6);
    DECLARE @cutoff DATETIME2(6);
    DECLARE @route_type VARCHAR(20);
    DECLARE @requester_person_key UNIQUEIDENTIFIER;
    DECLARE @audit_id BIGINT;
    DECLARE @now DATETIME2(6);
    SET @now = SYSUTCDATETIME();

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'INSTRUCTOR'
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    SELECT @section_instructor = cs.instructor_user_id,
           @entry_state = ge.entry_state,
           @old_mark_type = ge.mark_type,
           @old_percentage_raw = ge.percentage_raw,
           @old_percentage_normalized = ge.percentage_normalized,
           @old_grade = ge.seait_grade,
           @old_row_version = ge.row_version,
           @deadline = cs.grade_submission_deadline_utc,
           @cutoff = cs.late_change_cutoff_utc
    FROM dbo.grade_entries AS ge
    INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE ge.grade_entry_id = @grade_entry_id;

    IF @entry_state IS NULL
    BEGIN
        ;THROW 51315, 'Grade entry must be SUBMITTED or FINAL to create a change request.', 1;
    END;

    IF @actor_user_id <> @section_instructor
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    IF @entry_state NOT IN ('SUBMITTED','FINAL')
    BEGIN
        ;THROW 51315, 'Grade entry must be SUBMITTED or FINAL to create a change request.', 1;
    END;

    IF @old_mark_type <> 'NUMERIC' OR @proposed_mark_type <> 'NUMERIC'
    BEGIN
        ;THROW 51318, 'INC/DR mark transitions are held pending Registrar policy confirmation.', 1;
    END;

    IF @old_mark_type = 'NUMERIC' AND @old_grade <= 3.0 AND @proposed_mark_type = 'NUMERIC' AND @proposed_grade > @old_grade
    BEGIN
        ;THROW 51319, N'Passing grades cannot be downgraded or changed to a failing grade (SEAIT Student Handbook 2026 §7.3.5(1)); a numerically worse change to a passing grade is not permitted.', 1;
    END;

    IF @now < @deadline
    BEGIN
        SET @route_type = 'PRE_DEADLINE';
    END
    ELSE IF @now < @cutoff
    BEGIN
        SET @route_type = 'POST_DEADLINE';
    END
    ELSE
    BEGIN
        ;THROW 51316, 'The correction intake window has closed.', 1;
    END;

    IF EXISTS (
        SELECT 1
        FROM dbo.grade_change_requests
        WHERE grade_entry_id = @grade_entry_id
          AND request_status IN ('PENDING','RECOMMENDED','APPROVED')
    )
    BEGIN
        ;THROW 51317, 'An open change request already exists for this grade entry.', 1;
    END;

    SELECT @requester_person_key = person_key
    FROM dbo.users
    WHERE user_id = @actor_user_id;

    INSERT INTO dbo.grade_change_requests (
        grade_entry_id,
        requested_by,
        requester_person_key,
        route_type,
        old_mark_type,
        old_percentage_raw,
        old_percentage_normalized,
        old_grade,
        proposed_mark_type,
        proposed_percentage_raw,
        proposed_percentage_normalized,
        proposed_grade,
        proposed_component_scores_json,
        old_row_version,
        reason_code,
        reason_text,
        evidence_reference,
        request_status
    )
    VALUES (
        @grade_entry_id,
        @actor_user_id,
        @requester_person_key,
        @route_type,
        @old_mark_type,
        @old_percentage_raw,
        @old_percentage_normalized,
        @old_grade,
        @proposed_mark_type,
        @proposed_percentage_raw,
        @proposed_percentage_normalized,
        @proposed_grade,
        @proposed_component_scores_json,
        @old_row_version,
        @reason_code,
        @reason_text,
        @evidence_reference,
        'PENDING'
    );

    SET @change_request_id = SCOPE_IDENTITY();

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@change_request_id AS NVARCHAR(100));
    SET @v_details = N'{"route_type":"' + @route_type + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'CHANGE',
        @event_name = 'REQUEST_CREATED',
        @target_type = 'grade_change_requests',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
