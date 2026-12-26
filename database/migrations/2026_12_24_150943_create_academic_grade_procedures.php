<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveAcademicDepartment
    @actor_user_id BIGINT,
    @department_code NVARCHAR(30),
    @department_name NVARCHAR(160),
    @college_name NVARCHAR(160),
    @is_active BIT,
    @department_id BIGINT = NULL OUTPUT,
    @parent_department_id BIGINT = NULL
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveAcademicDepartment requires a caller-owned transaction.', 1;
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

    IF @department_id IS NULL
    BEGIN
        INSERT INTO dbo.academic_departments (
            department_code,
            department_name,
            college_name,
            parent_department_id,
            is_active
        )
        VALUES (
            @department_code,
            @department_name,
            @college_name,
            @parent_department_id,
            @is_active
        );

        SET @department_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.academic_departments
        SET department_code = @department_code,
            department_name = @department_name,
            college_name = @college_name,
            parent_department_id = @parent_department_id,
            is_active = @is_active
        WHERE department_id = @department_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@department_id AS NVARCHAR(100));
    SET @v_details = N'{"department_code":"' + @department_code + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'DEPARTMENT_SAVED',
        @target_type = 'academic_departments',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveAcademicTerm
    @actor_user_id BIGINT,
    @term_code NVARCHAR(30),
    @academic_year NVARCHAR(20),
    @semester_name NVARCHAR(30),
    @starts_on DATE,
    @ends_on DATE,
    @term_status VARCHAR(16),
    @term_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveAcademicTerm requires a caller-owned transaction.', 1;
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

    IF @ends_on < @starts_on
    BEGIN
        ;THROW 51302, 'Term end date must be on or after the start date.', 1;
    END;

    IF @term_status NOT IN ('DRAFT','ACTIVE','CLOSED')
    BEGIN
        ;THROW 51302, 'Term status must be DRAFT, ACTIVE or CLOSED.', 1;
    END;

    IF @term_id IS NULL
    BEGIN
        INSERT INTO dbo.academic_terms (
            term_code,
            academic_year,
            semester_name,
            starts_on,
            ends_on,
            term_status,
            created_by
        )
        VALUES (
            @term_code,
            @academic_year,
            @semester_name,
            @starts_on,
            @ends_on,
            @term_status,
            @actor_user_id
        );

        SET @term_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.academic_terms
        SET term_code = @term_code,
            academic_year = @academic_year,
            semester_name = @semester_name,
            starts_on = @starts_on,
            ends_on = @ends_on,
            term_status = @term_status
        WHERE term_id = @term_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@term_id AS NVARCHAR(100));
    SET @v_details = N'{"term_code":"' + @term_code + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'TERM_SAVED',
        @target_type = 'academic_terms',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveSubject
    @actor_user_id BIGINT,
    @department_id BIGINT,
    @subject_code NVARCHAR(40),
    @subject_title NVARCHAR(180),
    @units DECIMAL(5,2),
    @is_academic BIT,
    @includes_in_gwa BIT,
    @is_active BIT,
    @subject_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveSubject requires a caller-owned transaction.', 1;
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

    IF @units <= 0
    BEGIN
        ;THROW 51302, 'Subject units must be greater than zero.', 1;
    END;

    IF @subject_id IS NULL
    BEGIN
        INSERT INTO dbo.subjects (
            department_id,
            subject_code,
            subject_title,
            units,
            is_academic,
            includes_in_gwa,
            is_active
        )
        VALUES (
            @department_id,
            @subject_code,
            @subject_title,
            @units,
            @is_academic,
            @includes_in_gwa,
            @is_active
        );

        SET @subject_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.subjects
        SET department_id = @department_id,
            subject_code = @subject_code,
            subject_title = @subject_title,
            units = @units,
            is_academic = @is_academic,
            includes_in_gwa = @includes_in_gwa,
            is_active = @is_active
        WHERE subject_id = @subject_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@subject_id AS NVARCHAR(100));
    SET @v_details = N'{"subject_code":"' + @subject_code + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'SUBJECT_SAVED',
        @target_type = 'subjects',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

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
CREATE OR ALTER PROCEDURE dbo.usp_SaveEnrollment
    @actor_user_id BIGINT,
    @section_id BIGINT,
    @student_user_id BIGINT,
    @enrollment_status VARCHAR(16),
    @enrollment_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveEnrollment requires a caller-owned transaction.', 1;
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

    IF NOT EXISTS (
        SELECT 1
        FROM dbo.users
        WHERE user_id = @student_user_id
          AND is_active = 1
          AND role_code = 'STUDENT'
    )
    BEGIN
        ;THROW 51303, 'Target user is not an active student.', 1;
    END;

    IF @enrollment_id IS NULL
    BEGIN
        INSERT INTO dbo.enrollments (
            section_id,
            student_user_id,
            enrollment_status,
            created_by
        )
        VALUES (
            @section_id,
            @student_user_id,
            @enrollment_status,
            @actor_user_id
        );

        SET @enrollment_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        UPDATE dbo.enrollments
        SET enrollment_status = @enrollment_status,
            status_changed_at_utc = SYSUTCDATETIME()
        WHERE enrollment_id = @enrollment_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@enrollment_id AS NVARCHAR(100));
    SET @v_details = N'{"enrollment_status":"' + @enrollment_status + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACADEMIC',
        @event_name = 'ENROLLMENT_SAVED',
        @target_type = 'enrollments',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveGradeFormula
    @actor_user_id BIGINT,
    @section_id BIGINT,
    @version_no INT,
    @formula_name NVARCHAR(120),
    @definition_json NVARCHAR(MAX),
    @definition_hash_hex NVARCHAR(70),
    @effective_at_utc DATETIME2(6),
    @is_active BIT,
    @formula_version_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveGradeFormula requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @section_instructor BIGINT;
    DECLARE @locked_at DATETIME2(6);
    DECLARE @existing_submitted INT;
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'INSTRUCTOR'
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    SELECT @section_instructor = instructor_user_id
    FROM dbo.class_sections
    WHERE section_id = @section_id;

    IF @section_instructor IS NULL OR @section_instructor <> @actor_user_id
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    IF ISJSON(@definition_json) <> 1
    BEGIN
        ;THROW 51305, 'Formula definition must be valid JSON.', 1;
    END;

    -- The definition hash is recomputed here over the exact definition
    -- bytes received; a caller-supplied mismatch is rejected outright.
    DECLARE @definition_hash_computed BINARY(32);
    DECLARE @definition_hash_supplied BINARY(32);

    SET @definition_hash_computed = HASHBYTES('SHA2_256', CAST(@definition_json AS VARBINARY(MAX)));
    SET @definition_hash_supplied = TRY_CONVERT(BINARY(32), @definition_hash_hex, 1);

    IF @definition_hash_supplied IS NULL OR @definition_hash_supplied <> @definition_hash_computed
    BEGIN
        ;THROW 51350, 'Formula definition hash does not match the definition.', 1;
    END;

    -- Activating a formula must not silently orphan draft grades computed
    -- under another version: block with a clear error while drafts exist.
    IF @is_active = 1 AND EXISTS (
        SELECT 1
        FROM dbo.grade_entries AS ge
        INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
        WHERE e.section_id = @section_id
          AND ge.entry_state = 'DRAFT'
          AND (@formula_version_id IS NULL OR ge.formula_version_id <> @formula_version_id)
    )
    BEGIN
        ;THROW 51306, 'Cannot activate a new formula version while draft grades exist for this section.', 1;
    END;

    IF @formula_version_id IS NULL
    BEGIN
        DECLARE @definition_hash BINARY(32);
        SET @definition_hash = @definition_hash_computed;

        INSERT INTO dbo.grade_formula_versions (
            section_id,
            version_no,
            formula_name,
            definition_json,
            definition_hash,
            created_by,
            effective_at_utc,
            is_active
        )
        VALUES (
            @section_id,
            @version_no,
            @formula_name,
            @definition_json,
            @definition_hash,
            @actor_user_id,
            @effective_at_utc,
            @is_active
        );

        SET @formula_version_id = SCOPE_IDENTITY();
    END
    ELSE
    BEGIN
        SELECT @locked_at = locked_at_utc
        FROM dbo.grade_formula_versions
        WHERE formula_version_id = @formula_version_id;

        IF @locked_at IS NOT NULL
        BEGIN
            ;THROW 51306, 'Formula version is locked and cannot be changed.', 1;
        END;

        SELECT @existing_submitted = COUNT(*)
        FROM dbo.grade_entries
        WHERE formula_version_id = @formula_version_id
          AND entry_state IN ('DRAFT','SUBMITTED','FINAL');

        IF @existing_submitted > 0
        BEGIN
            ;THROW 51306, 'Formula version is locked and cannot be changed.', 1;
        END;

        DECLARE @definition_hash_update BINARY(32);
        SET @definition_hash_update = @definition_hash_computed;

        UPDATE dbo.grade_formula_versions
        SET formula_name = @formula_name,
            definition_json = @definition_json,
            definition_hash = @definition_hash_update,
            effective_at_utc = @effective_at_utc,
            is_active = @is_active
        WHERE formula_version_id = @formula_version_id;

        IF @@ROWCOUNT = 0
        BEGIN
            ;THROW 51302, 'Target record not found.', 1;
        END;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@formula_version_id AS NVARCHAR(100));
    SET @v_details = N'{"version_no":' + CAST(@version_no AS NVARCHAR(10)) + N',"formula_name":"' + @formula_name + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'GRADE',
        @event_name = 'FORMULA_SAVED',
        @target_type = 'grade_formula_versions',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SaveGradeDraft
    @actor_user_id BIGINT,
    @enrollment_id BIGINT,
    @formula_version_id BIGINT = NULL,
    @component_scores_json NVARCHAR(MAX) = NULL,
    @percentage_raw DECIMAL(12,8) = NULL,
    @percentage_normalized DECIMAL(5,1) = NULL,
    @seait_grade DECIMAL(2,1) = NULL,
    @mark_type VARCHAR(12) = 'NUMERIC',
    @grade_entry_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SaveGradeDraft requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @section_instructor BIGINT;
    DECLARE @existing_entry_state VARCHAR(18);
    DECLARE @existing_entry_id BIGINT;
    DECLARE @formula_section BIGINT;
    DECLARE @enrollment_section BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'INSTRUCTOR'
    BEGIN
        ;THROW 51307, 'Actor is not the assigned instructor for this enrollment.', 1;
    END;

    IF @mark_type NOT IN ('NUMERIC','INC','DR')
    BEGIN
        ;THROW 51308, 'Mark type must be NUMERIC, INC or DR.', 1;
    END;

    SELECT @section_instructor = cs.instructor_user_id,
           @enrollment_section = cs.section_id
    FROM dbo.enrollments AS e
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE e.enrollment_id = @enrollment_id;

    IF @section_instructor IS NULL OR @section_instructor <> @actor_user_id
    BEGIN
        ;THROW 51307, 'Actor is not the assigned instructor for this enrollment.', 1;
    END;

    IF @formula_version_id IS NOT NULL
    BEGIN
        SELECT @formula_section = section_id
        FROM dbo.grade_formula_versions
        WHERE formula_version_id = @formula_version_id;

        IF @formula_section IS NULL
        BEGIN
            ;THROW 51309, 'Formula version does not belong to this section.', 1;
        END;

        SELECT @section_instructor = cs.instructor_user_id
        FROM dbo.enrollments AS e
        INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
        WHERE e.enrollment_id = @enrollment_id;

        IF @formula_section <> @enrollment_section
        BEGIN
            ;THROW 51309, 'Formula version does not belong to this section.', 1;
        END;
    END;

    SELECT @existing_entry_state = entry_state,
           @existing_entry_id = grade_entry_id
    FROM dbo.grade_entries
    WHERE enrollment_id = @enrollment_id;

    IF @existing_entry_state IS NOT NULL AND @existing_entry_state <> 'DRAFT'
    BEGIN
        ;THROW 51310, 'Submitted grades are locked.', 1;
    END;

    IF @existing_entry_state IS NOT NULL
    BEGIN
        UPDATE dbo.grade_entries
        SET formula_version_id = @formula_version_id,
            component_scores_json = @component_scores_json,
            percentage_raw = @percentage_raw,
            percentage_normalized = @percentage_normalized,
            seait_grade = @seait_grade,
            mark_type = @mark_type,
            updated_at_utc = SYSUTCDATETIME()
        WHERE enrollment_id = @enrollment_id;

        SET @grade_entry_id = @existing_entry_id;
    END
    ELSE
    BEGIN
        INSERT INTO dbo.grade_entries (
            enrollment_id,
            formula_version_id,
            component_scores_json,
            percentage_raw,
            percentage_normalized,
            seait_grade,
            mark_type,
            entry_state
        )
        VALUES (
            @enrollment_id,
            @formula_version_id,
            @component_scores_json,
            @percentage_raw,
            @percentage_normalized,
            @seait_grade,
            @mark_type,
            'DRAFT'
        );

        SET @grade_entry_id = SCOPE_IDENTITY();
    END;

    DECLARE @audit_target NVARCHAR(100) = CAST(@grade_entry_id AS NVARCHAR(100));
    DECLARE @audit_details NVARCHAR(MAX) = CONCAT(N'{"mark_type":"', @mark_type, N'"}');
    DECLARE @draft_audit_id BIGINT;

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'GRADE',
        @event_name = 'GRADE_DRAFT_SAVED',
        @target_type = 'grade_entries',
        @target_id = @audit_target,
        @result = 'SUCCESS',
        @details_json = @audit_details,
        @audit_log_id = @draft_audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SubmitGradeSheet
    @actor_user_id BIGINT,
    @section_id BIGINT,
    @attestation_text NVARCHAR(500),
    @submitted_at_utc DATETIME2(6),
    @entries_json NVARCHAR(MAX),
    @submitted_count INT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @section_instructor BIGINT;
    DECLARE @section_status VARCHAR(16);
    DECLARE @section_deadline DATETIME2(6);
    DECLARE @expected_sequence BIGINT;
    DECLARE @seq BIGINT;
    DECLARE @audit_id BIGINT;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51311, 'Grade submission requires a caller-owned transaction.', 1;
    END;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'INSTRUCTOR'
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    SELECT @section_instructor = instructor_user_id,
           @section_status = section_status,
           @section_deadline = grade_submission_deadline_utc
    FROM dbo.class_sections
    WHERE section_id = @section_id;

    IF @section_instructor IS NULL OR @section_instructor <> @actor_user_id
    BEGIN
        ;THROW 51304, 'Actor is not the assigned instructor for this section.', 1;
    END;

    IF @section_status IS NULL OR @section_status <> 'OPEN'
    BEGIN
        ;THROW 51347, 'Section is not open for grade submission.', 1;
    END;

    IF @submitted_at_utc > @section_deadline
    BEGIN
        ;THROW 51348, 'Grade submission deadline has passed for this section.', 1;
    END;

    IF @attestation_text IS NULL OR LEN(LTRIM(RTRIM(@attestation_text))) = 0
    BEGIN
        ;THROW 51312, 'Attestation text is required.', 1;
    END;

    IF ISJSON(@entries_json) <> 1
    BEGIN
        ;THROW 51313, 'Grade entry list must be a valid JSON array.', 1;
    END;

    DECLARE @parsed_entries TABLE (
        grade_entry_id BIGINT NOT NULL,
        component_scores_json NVARCHAR(MAX) NULL,
        percentage_raw DECIMAL(12,8) NULL,
        percentage_normalized DECIMAL(5,1) NULL,
        seait_grade DECIMAL(2,1) NULL,
        mark_type VARCHAR(12) NULL,
        row_version_hex NVARCHAR(20) NULL,
        event_id UNIQUEIDENTIFIER NULL,
        canonical_event_bytes_hex NVARCHAR(MAX) NULL,
        entry_hash_hex NVARCHAR(70) NULL,
        key_version VARCHAR(30) NULL,
        grade_content_hash_hex NVARCHAR(70) NULL
    );

    INSERT INTO @parsed_entries (
        grade_entry_id,
        component_scores_json,
        percentage_raw,
        percentage_normalized,
        seait_grade,
        mark_type,
        row_version_hex,
        event_id,
        canonical_event_bytes_hex,
        entry_hash_hex,
        key_version,
        grade_content_hash_hex
    )
    SELECT
        grade_entry_id,
        component_scores_json,
        percentage_raw,
        percentage_normalized,
        seait_grade,
        mark_type,
        row_version_hex,
        event_id,
        canonical_event_bytes_hex,
        entry_hash_hex,
        key_version,
        grade_content_hash_hex
    FROM OPENJSON(@entries_json)
    WITH (
        grade_entry_id BIGINT '$.grade_entry_id',
        component_scores_json NVARCHAR(MAX) '$.component_scores_json',
        percentage_raw DECIMAL(12,8) '$.percentage_raw',
        percentage_normalized DECIMAL(5,1) '$.percentage_normalized',
        seait_grade DECIMAL(2,1) '$.seait_grade',
        mark_type VARCHAR(12) '$.mark_type',
        row_version_hex NVARCHAR(20) '$.row_version_hex',
        event_id UNIQUEIDENTIFIER '$.event_id',
        canonical_event_bytes_hex NVARCHAR(MAX) '$.canonical_event_bytes_hex',
        entry_hash_hex NVARCHAR(70) '$.entry_hash_hex',
        key_version VARCHAR(30) '$.key_version',
        grade_content_hash_hex NVARCHAR(70) '$.grade_content_hash_hex'
    );

    SELECT @expected_sequence = last_sequence
    FROM dbo.ledger_head
    WHERE head_id = 1;

    -- Roster completeness: every ENROLLED student in the section must have
    -- an entry in this submission. Partial sheets are rejected wholesale.
    IF EXISTS (
        SELECT 1
        FROM dbo.enrollments AS e
        WHERE e.section_id = @section_id
          AND e.enrollment_status = 'ENROLLED'
          AND NOT EXISTS (
            SELECT 1
            FROM @parsed_entries AS p
            INNER JOIN dbo.grade_entries AS ge ON ge.grade_entry_id = p.grade_entry_id
            WHERE ge.enrollment_id = e.enrollment_id
          )
    )
    BEGIN
        ;THROW 51349, 'Grade sheet is incomplete: every enrolled student must have a grade entry.', 1;
    END;

    DECLARE @entry_id BIGINT;
    DECLARE @current_state VARCHAR(18);
    DECLARE @db_row_version BINARY(8);
    DECLARE @db_section BIGINT;
    DECLARE @event_id_cur UNIQUEIDENTIFIER;
    DECLARE @canonical_hex NVARCHAR(MAX);
    DECLARE @entry_hash_cur NVARCHAR(70);
    DECLARE @key_version_cur VARCHAR(30);
    DECLARE @grade_content_hash_hex NVARCHAR(70);
    DECLARE @component_scores_json NVARCHAR(MAX);
    DECLARE @percentage_raw DECIMAL(12,8);
    DECLARE @percentage_normalized DECIMAL(5,1);
    DECLARE @seait_grade DECIMAL(2,1);
    DECLARE @row_version_hex NVARCHAR(20);
    DECLARE @converted_row_version BINARY(8);
    DECLARE @converted_canonical VARBINARY(MAX);
    DECLARE @converted_entry_hash BINARY(32);
    DECLARE @mark_type_cur VARCHAR(12);
    SET @submitted_count = 0;

    DECLARE entry_cursor CURSOR LOCAL FAST_FORWARD FOR
    SELECT grade_entry_id,
           component_scores_json,
           percentage_raw,
           percentage_normalized,
           seait_grade,
           mark_type,
           row_version_hex,
           event_id,
           canonical_event_bytes_hex,
           entry_hash_hex,
           key_version,
           grade_content_hash_hex
    FROM @parsed_entries;

    OPEN entry_cursor;

    FETCH NEXT FROM entry_cursor INTO
        @entry_id,
        @component_scores_json,
        @percentage_raw,
        @percentage_normalized,
        @seait_grade,
        @mark_type_cur,
        @row_version_hex,
        @event_id_cur,
        @canonical_hex,
        @entry_hash_cur,
        @key_version_cur,
        @grade_content_hash_hex;

    WHILE @@FETCH_STATUS = 0
    BEGIN
        SELECT @current_state = entry_state,
               @db_row_version = row_version
        FROM dbo.grade_entries
        WHERE grade_entry_id = @entry_id;

        IF @current_state IS NULL
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51313, 'Grade entry does not exist in this section.', 1;
        END;

        IF @current_state <> 'DRAFT'
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51314, 'Grade entry is locked or changed concurrently.', 1;
        END;

        SET @converted_row_version = CONVERT(BINARY(8), @row_version_hex, 1);

        IF @db_row_version <> @converted_row_version
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51314, 'Grade entry is locked or changed concurrently.', 1;
        END;

        IF @mark_type_cur NOT IN ('NUMERIC','INC','DR')
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51313, 'Invalid mark type in grade entry list.', 1;
        END;

        IF @mark_type_cur = 'NUMERIC'
           AND (@percentage_raw IS NULL OR @percentage_normalized IS NULL OR @seait_grade IS NULL)
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51349, 'Grade sheet is incomplete: numeric entries require percentage and grade values.', 1;
        END;

        SELECT @db_section = cs.section_id
        FROM dbo.grade_entries AS ge
        INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
        INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
        WHERE ge.grade_entry_id = @entry_id;

        IF @db_section <> @section_id
        BEGIN
            CLOSE entry_cursor;
            DEALLOCATE entry_cursor;
            ;THROW 51313, 'Grade entry does not belong to this section.', 1;
        END;

        UPDATE dbo.grade_entries
        SET component_scores_json = @component_scores_json,
            percentage_raw = @percentage_raw,
            percentage_normalized = @percentage_normalized,
            seait_grade = @seait_grade,
            mark_type = @mark_type_cur,
            entry_state = 'SUBMITTED',
            submitted_by = @actor_user_id,
            submitted_at_utc = @submitted_at_utc,
            grade_content_hash = CONVERT(BINARY(32), @grade_content_hash_hex, 1),
            updated_at_utc = SYSUTCDATETIME()
        WHERE grade_entry_id = @entry_id;

        SET @canonical_hex = @canonical_hex;
        SET @entry_hash_cur = @entry_hash_cur;
        SET @key_version_cur = @key_version_cur;

        SET @converted_canonical = CONVERT(VARBINARY(MAX), @canonical_hex, 1);
        SET @converted_entry_hash = CONVERT(BINARY(32), @entry_hash_cur, 1);

        EXEC dbo.usp_AppendLedgerEvent
            @event_id = @event_id_cur,
            @event_type = 'GRADE_SUBMITTED',
            @aggregate_type = 'grade_entry',
            @aggregate_id = @entry_id,
            @actor_user_id = @actor_user_id,
            @recorded_at_utc = @submitted_at_utc,
            @canonical_event_bytes = @converted_canonical,
            @entry_hash = @converted_entry_hash,
            @key_version = @key_version_cur,
            @expected_previous_sequence = @expected_sequence,
            @sequence_no = @seq OUTPUT;

        SET @expected_sequence = @seq;

        UPDATE dbo.grade_entries
        SET last_ledger_sequence = @seq
        WHERE grade_entry_id = @entry_id;

        SET @submitted_count = @submitted_count + 1;

        FETCH NEXT FROM entry_cursor INTO
            @entry_id,
            @component_scores_json,
            @percentage_raw,
            @percentage_normalized,
            @seait_grade,
            @mark_type_cur,
            @row_version_hex,
            @event_id_cur,
            @canonical_hex,
            @entry_hash_cur,
            @key_version_cur,
            @grade_content_hash_hex;
    END;

    CLOSE entry_cursor;
    DEALLOCATE entry_cursor;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@section_id AS NVARCHAR(100));
    SET @v_details = N'{"submitted_count":' + CAST(@submitted_count AS NVARCHAR(10)) + N'}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'GRADE',
        @event_name = 'SHEET_SUBMITTED',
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
        ;THROW 51319, 'A numerically worse change to a passing grade is blocked pending policy confirmation.', 1;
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

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_RecordGradeChangeDecision
    @actor_user_id BIGINT,
    @change_request_id BIGINT,
    @decision VARCHAR(16),
    @decision_reason NVARCHAR(2000),
    @totp_verified_at_utc DATETIME2(6),
    @totp_action_hash BINARY(32) = NULL,
    @event_id UNIQUEIDENTIFIER = NULL,
    @recorded_at_utc DATETIME2(6) = NULL,
    @canonical_event_bytes_hex NVARCHAR(MAX) = NULL,
    @entry_hash_hex NVARCHAR(70) = NULL,
    @key_version VARCHAR(30) = NULL,
    @expected_previous_sequence BIGINT = NULL,
    @approval_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_RecordGradeChangeDecision requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @actor_person_key UNIQUEIDENTIFIER;
    DECLARE @requester_person_key UNIQUEIDENTIFIER;
    DECLARE @request_status VARCHAR(20);
    DECLARE @route_type VARCHAR(20);
    DECLARE @grade_entry_id BIGINT;
    DECLARE @instructor_user_id BIGINT;
    DECLARE @program_head_user_id BIGINT;
    DECLARE @college_dean_user_id BIGINT;
    DECLARE @expected_role VARCHAR(24);
    DECLARE @expected_step TINYINT;
    DECLARE @expected_decision VARCHAR(16);
    DECLARE @next_status VARCHAR(20);
    DECLARE @old_mark_type VARCHAR(12);
    DECLARE @old_percentage_raw DECIMAL(12,8);
    DECLARE @old_percentage_normalized DECIMAL(5,1);
    DECLARE @old_grade DECIMAL(2,1);
    DECLARE @proposed_mark_type VARCHAR(12);
    DECLARE @proposed_percentage_raw DECIMAL(12,8);
    DECLARE @proposed_percentage_normalized DECIMAL(5,1);
    DECLARE @proposed_grade DECIMAL(2,1);
    DECLARE @audit_id BIGINT;
    DECLARE @seq BIGINT;
    DECLARE @converted_canonical VARBINARY(MAX);
    DECLARE @converted_entry_hash BINARY(32);

    SELECT @actor_role = role_code,
           @actor_person_key = person_key
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL
    BEGIN
        ;THROW 51325, 'Actor role is not authorized for this decision step.', 1;
    END;

    SELECT @request_status = request_status,
           @route_type = route_type,
           @requester_person_key = requester_person_key,
           @grade_entry_id = grade_entry_id
    FROM dbo.grade_change_requests
    WHERE change_request_id = @change_request_id;

    IF @request_status IS NULL
    BEGIN
        ;THROW 51320, 'Request is not awaiting a decision.', 1;
    END;

    IF @request_status NOT IN ('PENDING','RECOMMENDED')
    BEGIN
        ;THROW 51320, 'Request is not awaiting a decision.', 1;
    END;

    IF @totp_verified_at_utc IS NULL
    BEGIN
        ;THROW 51321, 'A fresh TOTP verification timestamp is required.', 1;
    END;

    IF @actor_person_key = @requester_person_key
    BEGIN
        ;THROW 51322, 'Maker-checker violation: requester cannot decide their own request.', 1;
    END;

    IF EXISTS (
        SELECT 1
        FROM dbo.grade_change_approvals
        WHERE change_request_id = @change_request_id
          AND approver_person_key = @actor_person_key
    )
    BEGIN
        ;THROW 51323, 'This person has already recorded a decision on this request.', 1;
    END;

    SELECT @instructor_user_id = cs.instructor_user_id,
           @program_head_user_id = cs.program_head_user_id,
           @college_dean_user_id = cs.college_dean_user_id,
           @old_mark_type = ge.mark_type,
           @old_percentage_raw = ge.percentage_raw,
           @old_percentage_normalized = ge.percentage_normalized,
           @old_grade = ge.seait_grade,
           @proposed_mark_type = gcr.proposed_mark_type,
           @proposed_percentage_raw = gcr.proposed_percentage_raw,
           @proposed_percentage_normalized = gcr.proposed_percentage_normalized,
           @proposed_grade = gcr.proposed_grade
    FROM dbo.grade_change_requests AS gcr
    INNER JOIN dbo.grade_entries AS ge ON gcr.grade_entry_id = ge.grade_entry_id
    INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE gcr.change_request_id = @change_request_id;

    IF @route_type = 'PRE_DEADLINE' AND @request_status = 'PENDING'
    BEGIN
        SET @expected_role = 'PROGRAM_HEAD';
        SET @expected_step = 1;
        IF @decision = 'RECOMMEND'
        BEGIN
            SET @expected_decision = 'RECOMMEND';
            SET @next_status = 'RECOMMENDED';
        END
        ELSE IF @decision = 'REJECT'
        BEGIN
            SET @expected_decision = 'REJECT';
            SET @next_status = 'REJECTED';
        END
        ELSE
        BEGIN
            ;THROW 51324, 'Decision must be RECOMMEND or REJECT for this step.', 1;
        END;
    END
    ELSE IF @route_type = 'PRE_DEADLINE' AND @request_status = 'RECOMMENDED'
    BEGIN
        SET @expected_role = 'COLLEGE_DEAN';
        SET @expected_step = 2;
        IF @decision = 'APPROVE'
        BEGIN
            SET @expected_decision = 'APPROVE';
            SET @next_status = 'APPROVED';
        END
        ELSE IF @decision = 'REJECT'
        BEGIN
            SET @expected_decision = 'REJECT';
            SET @next_status = 'REJECTED';
        END
        ELSE
        BEGIN
            ;THROW 51324, 'Decision must be APPROVE or REJECT for this step.', 1;
        END;
    END
    ELSE IF @route_type = 'POST_DEADLINE' AND @request_status = 'PENDING'
    BEGIN
        SET @expected_role = 'VPAA';
        SET @expected_step = 1;
        IF @decision = 'APPROVE'
        BEGIN
            SET @expected_decision = 'APPROVE';
            SET @next_status = 'APPROVED';
        END
        ELSE IF @decision = 'REJECT'
        BEGIN
            SET @expected_decision = 'REJECT';
            SET @next_status = 'REJECTED';
        END
        ELSE
        BEGIN
            ;THROW 51324, 'Decision must be APPROVE or REJECT for this step.', 1;
        END;
    END
    ELSE
    BEGIN
        ;THROW 51320, 'Request is not awaiting a decision.', 1;
    END;

    IF @actor_role <> @expected_role
    BEGIN
        ;THROW 51325, 'Actor role is not authorized for this decision step.', 1;
    END;

    IF @expected_role = 'PROGRAM_HEAD'
    BEGIN
        IF @program_head_user_id IS NULL OR @program_head_user_id <> @actor_user_id
        BEGIN
            ;THROW 51325, 'Actor role is not authorized for this decision step.', 1;
        END;
    END
    ELSE IF @expected_role = 'COLLEGE_DEAN'
    BEGIN
        IF @college_dean_user_id IS NULL OR @college_dean_user_id <> @actor_user_id
        BEGIN
            ;THROW 51325, 'Actor role is not authorized for this decision step.', 1;
        END;
    END;

    IF @decision = 'APPROVE'
       AND (@event_id IS NULL OR @recorded_at_utc IS NULL OR @canonical_event_bytes_hex IS NULL
            OR @entry_hash_hex IS NULL OR @key_version IS NULL OR @expected_previous_sequence IS NULL)
    BEGIN
        ;THROW 51326, 'Ledger event parameters are required when approving a grade change.', 1;
    END;

    -- Bind the TOTP verification to this exact action (actor, request, entry,
    -- role/step, decision, old and proposed values, verification time). The
    -- hash is computed here authoritatively; any caller-supplied value is
    -- overwritten, so decision rows never carry a NULL action hash (P1-06).
    SET @totp_action_hash = HASHBYTES('SHA2_256', CAST(CONCAT(
        'BAKAS-TOTP-ACTION-V1|', @actor_user_id, '|', @change_request_id, '|', @grade_entry_id, '|',
        @expected_role, '|', @expected_step, '|', @decision, '|',
        @old_mark_type, '|', CONVERT(VARCHAR(40), @old_percentage_raw), '|', CONVERT(VARCHAR(40), @old_percentage_normalized), '|', CONVERT(VARCHAR(40), @old_grade), '|',
        @proposed_mark_type, '|', CONVERT(VARCHAR(40), @proposed_percentage_raw), '|', CONVERT(VARCHAR(40), @proposed_percentage_normalized), '|', CONVERT(VARCHAR(40), @proposed_grade), '|',
        CONVERT(VARCHAR(33), @totp_verified_at_utc, 121)
    ) AS VARBINARY(MAX)));

    INSERT INTO dbo.grade_change_approvals (
        change_request_id,
        step_no,
        required_role_code,
        decision,
        decided_by,
        approver_person_key,
        decision_reason,
        totp_verified_at_utc,
        totp_action_hash
    )
    VALUES (
        @change_request_id,
        @expected_step,
        @expected_role,
        @decision,
        @actor_user_id,
        @actor_person_key,
        @decision_reason,
        @totp_verified_at_utc,
        @totp_action_hash
    );

    SET @approval_id = SCOPE_IDENTITY();

    UPDATE dbo.grade_change_requests
    SET request_status = @next_status
    WHERE change_request_id = @change_request_id;

    -- Final approval seals a GRADE_CHANGE_APPROVED ledger event in the same
    -- transaction (appended via the ownership chain, mirroring
    -- usp_ApplyApprovedGradeChange). RECOMMEND/REJECT append nothing.
    IF @decision = 'APPROVE'
    BEGIN
        SET @converted_canonical = CONVERT(VARBINARY(MAX), @canonical_event_bytes_hex, 1);
        SET @converted_entry_hash = CONVERT(BINARY(32), @entry_hash_hex, 1);

        EXEC dbo.usp_AppendLedgerEvent
            @event_id = @event_id,
            @event_type = 'GRADE_CHANGE_APPROVED',
            @aggregate_type = 'grade_entry',
            @aggregate_id = @grade_entry_id,
            @actor_user_id = @actor_user_id,
            @recorded_at_utc = @recorded_at_utc,
            @canonical_event_bytes = @converted_canonical,
            @entry_hash = @converted_entry_hash,
            @key_version = @key_version,
            @expected_previous_sequence = @expected_previous_sequence,
            @sequence_no = @seq OUTPUT;
    END;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@change_request_id AS NVARCHAR(100));
    SET @v_details = N'{"decision":"' + @decision + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'CHANGE',
        @event_name = 'DECISION_RECORDED',
        @target_type = 'grade_change_requests',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_ApplyApprovedGradeChange
    @actor_user_id BIGINT,
    @change_request_id BIGINT,
    @event_id UNIQUEIDENTIFIER,
    @recorded_at_utc DATETIME2(6),
    @canonical_event_bytes_hex NVARCHAR(MAX),
    @entry_hash_hex NVARCHAR(70),
    @key_version VARCHAR(30),
    @expected_previous_sequence BIGINT,
    @grade_content_hash_hex NVARCHAR(70) = NULL,
    @supersede_event_id UNIQUEIDENTIFIER = NULL,
    @supersede_recorded_at_utc DATETIME2(6) = NULL,
    @supersede_canonical_event_bytes_hex NVARCHAR(MAX) = NULL,
    @supersede_entry_hash_hex NVARCHAR(70) = NULL,
    @supersede_key_version VARCHAR(30) = NULL,
    @supersede_expected_previous_sequence BIGINT = NULL,
    @sequence_no BIGINT = NULL OUTPUT,
    @supersede_sequence_no BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ApplyApprovedGradeChange requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @old_row_version BINARY(8);
    DECLARE @grade_entry_id BIGINT;
    DECLARE @student_user_id BIGINT;
    DECLARE @seq BIGINT;
    DECLARE @proposed_mark_type VARCHAR(12);
    DECLARE @proposed_percentage_raw DECIMAL(12,8);
    DECLARE @proposed_percentage_normalized DECIMAL(5,1);
    DECLARE @proposed_grade DECIMAL(2,1);
    DECLARE @proposed_component_scores_json NVARCHAR(MAX);
    DECLARE @superseded_slip_id BIGINT;
    DECLARE @term_id BIGINT;
    DECLARE @converted_canonical VARBINARY(MAX);
    DECLARE @converted_entry_hash BINARY(32);
    DECLARE @request_status VARCHAR(20);
    DECLARE @audit_id BIGINT;

    IF @event_id IS NULL OR @recorded_at_utc IS NULL OR @canonical_event_bytes_hex IS NULL
       OR @entry_hash_hex IS NULL OR @key_version IS NULL OR @expected_previous_sequence IS NULL
    BEGIN
        ;THROW 51341, 'Ledger event parameters are required to apply an approved grade change.', 1;
    END;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'REGISTRAR'
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    SELECT @request_status = request_status
    FROM dbo.grade_change_requests
    WHERE change_request_id = @change_request_id;

    IF @request_status IS NULL OR @request_status <> 'APPROVED'
    BEGIN
        ;THROW 51326, 'Request is not fully approved for application.', 1;
    END;

    SELECT @old_row_version = gcr.old_row_version,
           @grade_entry_id = gcr.grade_entry_id,
           @proposed_mark_type = gcr.proposed_mark_type,
           @proposed_percentage_raw = gcr.proposed_percentage_raw,
           @proposed_percentage_normalized = gcr.proposed_percentage_normalized,
           @proposed_grade = gcr.proposed_grade,
           @proposed_component_scores_json = gcr.proposed_component_scores_json,
           @term_id = cs.term_id,
           @student_user_id = e.student_user_id
    FROM dbo.grade_change_requests AS gcr
    INNER JOIN dbo.grade_entries AS ge ON gcr.grade_entry_id = ge.grade_entry_id
    INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE gcr.change_request_id = @change_request_id;

    IF @grade_entry_id IS NULL
    BEGIN
        ;THROW 51327, 'Grade changed since the request was captured; the request cannot be applied.', 1;
    END;

    IF EXISTS (
        SELECT 1
        FROM dbo.grade_entries
        WHERE grade_entry_id = @grade_entry_id
          AND row_version <> @old_row_version
    )
    BEGIN
        ;THROW 51327, 'Grade changed since the request was captured; the request cannot be applied.', 1;
    END;

    -- Full-content apply (P0-09): the proposed component snapshot and the
    -- caller-computed content hash are mandatory and are written together
    -- with the grade values. Fail closed before any mutation when either
    -- is missing, and when an issued slip will be superseded without its
    -- SLIP_SUPERSEDED ledger parameters.
    IF @proposed_mark_type = 'NUMERIC' AND @proposed_component_scores_json IS NULL
    BEGIN
        ;THROW 51345, 'Proposed component scores are required to apply an approved grade change.', 1;
    END;

    IF @grade_content_hash_hex IS NULL OR LEN(LTRIM(RTRIM(@grade_content_hash_hex))) = 0
    BEGIN
        ;THROW 51346, 'Grade content hash is required to apply an approved grade change.', 1;
    END;

    SELECT @superseded_slip_id = grade_slip_id
    FROM dbo.grade_slips
    WHERE student_user_id = @student_user_id
      AND term_id = @term_id
      AND slip_status = 'VALID';

    IF @superseded_slip_id IS NOT NULL
       AND (@supersede_event_id IS NULL OR @supersede_recorded_at_utc IS NULL
            OR @supersede_canonical_event_bytes_hex IS NULL OR @supersede_entry_hash_hex IS NULL
            OR @supersede_key_version IS NULL OR @supersede_expected_previous_sequence IS NULL)
    BEGIN
        ;THROW 51344, 'SLIP_SUPERSEDED ledger event parameters are required to apply an approved grade change with an issued slip.', 1;
    END;

    UPDATE dbo.grade_entries
    SET mark_type = @proposed_mark_type,
        percentage_raw = @proposed_percentage_raw,
        percentage_normalized = @proposed_percentage_normalized,
        seait_grade = @proposed_grade,
        component_scores_json = @proposed_component_scores_json,
        grade_content_hash = CONVERT(BINARY(32), @grade_content_hash_hex, 1),
        updated_at_utc = SYSUTCDATETIME()
    WHERE grade_entry_id = @grade_entry_id;

    SET @converted_canonical = CONVERT(VARBINARY(MAX), @canonical_event_bytes_hex, 1);
    SET @converted_entry_hash = CONVERT(BINARY(32), @entry_hash_hex, 1);

    EXEC dbo.usp_AppendLedgerEvent
        @event_id = @event_id,
        @event_type = 'GRADE_CHANGE_APPLIED',
        @aggregate_type = 'grade_entry',
        @aggregate_id = @grade_entry_id,
        @actor_user_id = @actor_user_id,
        @recorded_at_utc = @recorded_at_utc,
        @canonical_event_bytes = @converted_canonical,
        @entry_hash = @converted_entry_hash,
        @key_version = @key_version,
        @expected_previous_sequence = @expected_previous_sequence,
        @sequence_no = @seq OUTPUT;

    UPDATE dbo.grade_entries
    SET last_ledger_sequence = @seq
    WHERE grade_entry_id = @grade_entry_id;

    UPDATE dbo.grade_change_requests
    SET request_status = 'APPLIED',
        applied_at_utc = SYSUTCDATETIME(),
        applied_by = @actor_user_id
    WHERE change_request_id = @change_request_id;

    IF @superseded_slip_id IS NOT NULL
    BEGIN
        DECLARE @supersede_converted_canonical VARBINARY(MAX);
        DECLARE @supersede_converted_entry_hash BINARY(32);

        SET @supersede_converted_canonical = CONVERT(VARBINARY(MAX), @supersede_canonical_event_bytes_hex, 1);
        SET @supersede_converted_entry_hash = CONVERT(BINARY(32), @supersede_entry_hash_hex, 1);

        EXEC dbo.usp_AppendLedgerEvent
            @event_id = @supersede_event_id,
            @event_type = 'SLIP_SUPERSEDED',
            @aggregate_type = 'grade_slip',
            @aggregate_id = @superseded_slip_id,
            @actor_user_id = @actor_user_id,
            @recorded_at_utc = @supersede_recorded_at_utc,
            @canonical_event_bytes = @supersede_converted_canonical,
            @entry_hash = @supersede_converted_entry_hash,
            @key_version = @supersede_key_version,
            @expected_previous_sequence = @supersede_expected_previous_sequence,
            @sequence_no = @supersede_sequence_no OUTPUT;
    END;

    UPDATE dbo.grade_slips
    SET slip_status = 'SUPERSEDED'
    WHERE student_user_id = @student_user_id
      AND term_id = @term_id
      AND slip_status = 'VALID';

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@change_request_id AS NVARCHAR(100));
    SET @v_details = N'{"grade_entry_id":' + CAST(@grade_entry_id AS NVARCHAR(10)) + N'}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'CHANGE',
        @event_name = 'APPROVED_CHANGE_APPLIED',
        @target_type = 'grade_change_requests',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_IssueGradeSlip
    @actor_user_id BIGINT,
    @student_user_id BIGINT,
    @term_id BIGINT,
    @version_no INT,
    @snapshot_bytes_hex NVARCHAR(MAX),
    @snapshot_hash_hex NVARCHAR(70),
    @signature_hex NVARCHAR(70),
    @signing_key_version VARCHAR(30),
    @verification_token_hash_hex NVARCHAR(70),
    @event_id UNIQUEIDENTIFIER,
    @recorded_at_utc DATETIME2(6),
    @canonical_event_bytes_hex NVARCHAR(MAX),
    @entry_hash_hex NVARCHAR(70),
    @key_version VARCHAR(30),
    @expected_previous_sequence BIGINT,
    @grade_slip_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_IssueGradeSlip requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;
    DECLARE @converted_snapshot VARBINARY(MAX);
    DECLARE @converted_snapshot_hash BINARY(32);
    DECLARE @converted_signature BINARY(32);
    DECLARE @converted_token_hash BINARY(32);
    DECLARE @converted_canonical VARBINARY(MAX);
    DECLARE @converted_entry_hash BINARY(32);
    DECLARE @seq BIGINT;

    IF @event_id IS NULL OR @recorded_at_utc IS NULL OR @canonical_event_bytes_hex IS NULL
       OR @entry_hash_hex IS NULL OR @key_version IS NULL OR @expected_previous_sequence IS NULL
       OR @snapshot_bytes_hex IS NULL OR @snapshot_hash_hex IS NULL OR @signature_hex IS NULL
       OR @signing_key_version IS NULL OR @verification_token_hash_hex IS NULL
    BEGIN
        ;THROW 51342, 'Ledger and snapshot parameters are required to issue a grade slip.', 1;
    END;

    IF @grade_slip_id IS NULL
    BEGIN
        ;THROW 51351, 'An explicit sequence-allocated grade slip ID is required to issue a grade slip.', 1;
    END;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'REGISTRAR'
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    IF NOT EXISTS (
        SELECT 1
        FROM dbo.users
        WHERE user_id = @student_user_id
          AND role_code = 'STUDENT'
    )
    BEGIN
        ;THROW 51328, 'Target user is not a student.', 1;
    END;

    UPDATE dbo.grade_slips
    SET slip_status = 'SUPERSEDED'
    WHERE student_user_id = @student_user_id
      AND term_id = @term_id
      AND slip_status = 'VALID';

    SET @converted_snapshot = CONVERT(VARBINARY(MAX), @snapshot_bytes_hex, 1);
    SET @converted_snapshot_hash = CONVERT(BINARY(32), @snapshot_hash_hex, 1);
    SET @converted_signature = CONVERT(BINARY(32), @signature_hex, 1);
    SET @converted_token_hash = CONVERT(BINARY(32), @verification_token_hash_hex, 1);

    SET IDENTITY_INSERT dbo.grade_slips ON;

    INSERT INTO dbo.grade_slips (
        grade_slip_id,
        student_user_id,
        term_id,
        version_no,
        snapshot_bytes,
        snapshot_hash,
        signature,
        signing_key_version,
        verification_token_hash,
        slip_status,
        issued_by
    )
    VALUES (
        @grade_slip_id,
        @student_user_id,
        @term_id,
        @version_no,
        @converted_snapshot,
        @converted_snapshot_hash,
        @converted_signature,
        @signing_key_version,
        @converted_token_hash,
        'VALID',
        @actor_user_id
    );

    SET IDENTITY_INSERT dbo.grade_slips OFF;

    SET @converted_canonical = CONVERT(VARBINARY(MAX), @canonical_event_bytes_hex, 1);
    SET @converted_entry_hash = CONVERT(BINARY(32), @entry_hash_hex, 1);

    EXEC dbo.usp_AppendLedgerEvent
        @event_id = @event_id,
        @event_type = 'SLIP_ISSUED',
        @aggregate_type = 'grade_slip',
        @aggregate_id = @grade_slip_id,
        @actor_user_id = @actor_user_id,
        @recorded_at_utc = @recorded_at_utc,
        @canonical_event_bytes = @converted_canonical,
        @entry_hash = @converted_entry_hash,
        @key_version = @key_version,
        @expected_previous_sequence = @expected_previous_sequence,
        @sequence_no = @seq OUTPUT;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@grade_slip_id AS NVARCHAR(100));
    SET @v_details = N'{"version_no":' + CAST(@version_no AS NVARCHAR(10)) + N'}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SLIP',
        @event_name = 'SLIP_ISSUED',
        @target_type = 'grade_slips',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_RevokeGradeSlip
    @actor_user_id BIGINT,
    @grade_slip_id BIGINT,
    @revocation_reason NVARCHAR(1000),
    @event_id UNIQUEIDENTIFIER,
    @recorded_at_utc DATETIME2(6),
    @canonical_event_bytes_hex NVARCHAR(MAX),
    @entry_hash_hex NVARCHAR(70),
    @key_version VARCHAR(30),
    @expected_previous_sequence BIGINT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_RevokeGradeSlip requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;
    DECLARE @slip_status VARCHAR(16);
    DECLARE @recorded_at DATETIME2(6);
    DECLARE @converted_canonical VARBINARY(MAX);
    DECLARE @converted_entry_hash BINARY(32);
    DECLARE @seq BIGINT;

    IF @event_id IS NULL OR @recorded_at_utc IS NULL OR @canonical_event_bytes_hex IS NULL
       OR @entry_hash_hex IS NULL OR @key_version IS NULL OR @expected_previous_sequence IS NULL
    BEGIN
        ;THROW 51343, 'Ledger event parameters are required to revoke a grade slip.', 1;
    END;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'REGISTRAR'
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    IF @revocation_reason IS NULL OR LEN(LTRIM(RTRIM(@revocation_reason))) = 0
    BEGIN
        ;THROW 51329, 'A revocation reason is required.', 1;
    END;

    SELECT @slip_status = slip_status
    FROM dbo.grade_slips
    WHERE grade_slip_id = @grade_slip_id;

    IF @slip_status IS NULL OR @slip_status <> 'VALID'
    BEGIN
        ;THROW 51330, 'Only a currently valid slip can be revoked.', 1;
    END;

    UPDATE dbo.grade_slips
    SET slip_status = 'REVOKED',
        revoked_by = @actor_user_id,
        revoked_at_utc = SYSUTCDATETIME(),
        revocation_reason = @revocation_reason
    WHERE grade_slip_id = @grade_slip_id;

    SET @recorded_at = @recorded_at_utc;
    SET @converted_canonical = CONVERT(VARBINARY(MAX), @canonical_event_bytes_hex, 1);
    SET @converted_entry_hash = CONVERT(BINARY(32), @entry_hash_hex, 1);

    EXEC dbo.usp_AppendLedgerEvent
        @event_id = @event_id,
        @event_type = 'SLIP_REVOKED',
        @aggregate_type = 'grade_slip',
        @aggregate_id = @grade_slip_id,
        @actor_user_id = @actor_user_id,
        @recorded_at_utc = @recorded_at,
        @canonical_event_bytes = @converted_canonical,
        @entry_hash = @converted_entry_hash,
        @key_version = @key_version,
        @expected_previous_sequence = @expected_previous_sequence,
        @sequence_no = @seq OUTPUT;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@grade_slip_id AS NVARCHAR(100));
    SET @v_details = N'{"slip_status":"REVOKED"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SLIP',
        @event_name = 'SLIP_REVOKED',
        @target_type = 'grade_slips',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_CreateGradeConcernTicket
    @actor_user_id BIGINT,
    @enrollment_id BIGINT,
    @category VARCHAR(30),
    @message NVARCHAR(3000),
    @ticket_id BIGINT = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_CreateGradeConcernTicket requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;
    DECLARE @ticket_student BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role <> 'STUDENT'
    BEGIN
        ;THROW 51331, 'Students may only open concerns for their own enrollment.', 1;
    END;

    SELECT @ticket_student = student_user_id
    FROM dbo.enrollments
    WHERE enrollment_id = @enrollment_id;

    IF @ticket_student IS NULL OR @ticket_student <> @actor_user_id
    BEGIN
        ;THROW 51331, 'Students may only open concerns for their own enrollment.', 1;
    END;

    IF @message IS NULL OR LEN(LTRIM(RTRIM(@message))) = 0
    BEGIN
        ;THROW 51332, 'A message is required.', 1;
    END;

    INSERT INTO dbo.grade_concern_tickets (
        enrollment_id,
        student_user_id,
        category,
        message,
        ticket_status
    )
    VALUES (
        @enrollment_id,
        @actor_user_id,
        @category,
        @message,
        'OPEN'
    );

    SET @ticket_id = SCOPE_IDENTITY();

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@ticket_id AS NVARCHAR(100));
    SET @v_details = N'{"category":"' + @category + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'CONCERN',
        @event_name = 'TICKET_CREATED',
        @target_type = 'grade_concern_tickets',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_UpdateGradeConcernTicket
    @actor_user_id BIGINT,
    @ticket_id BIGINT,
    @ticket_status VARCHAR(16),
    @staff_response NVARCHAR(3000) = NULL,
    @assigned_to BIGINT = NULL
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_UpdateGradeConcernTicket requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @ticket_section_instructor BIGINT;
    DECLARE @current_ticket_status VARCHAR(16);
    DECLARE @existing_assigned_to BIGINT;
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL OR @actor_role NOT IN ('INSTRUCTOR','REGISTRAR','PROGRAM_HEAD','COLLEGE_DEAN','VPAA')
    BEGIN
        ;THROW 51333, 'Actor is not authorized to respond to concern tickets.', 1;
    END;

    SELECT @current_ticket_status = gct.ticket_status,
           @existing_assigned_to = gct.assigned_to,
           @ticket_section_instructor = cs.instructor_user_id
    FROM dbo.grade_concern_tickets AS gct
    INNER JOIN dbo.enrollments AS e ON gct.enrollment_id = e.enrollment_id
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE gct.ticket_id = @ticket_id;

    IF @current_ticket_status IS NULL
    BEGIN
        ;THROW 51302, 'Target record not found.', 1;
    END;

    -- Responders: Registrar, the section's assigned instructor, or the
    -- explicitly assigned staff member on the ticket.
    IF NOT (
        @actor_role = 'REGISTRAR'
        OR (@actor_role = 'INSTRUCTOR' AND @ticket_section_instructor IS NOT NULL AND @ticket_section_instructor = @actor_user_id)
        OR (@existing_assigned_to IS NOT NULL AND @existing_assigned_to = @actor_user_id)
    )
    BEGIN
        ;THROW 51333, 'Actor is not authorized to respond to concern tickets.', 1;
    END;

    IF @ticket_status NOT IN ('OPEN','IN_REVIEW','RESOLVED','CLOSED')
    BEGIN
        ;THROW 51334, 'Ticket status must be OPEN, IN_REVIEW, RESOLVED or CLOSED.', 1;
    END;

    -- Legal transitions only: OPEN -> IN_REVIEW -> RESOLVED or CLOSED (terminal).
    IF NOT (
        (@current_ticket_status = 'OPEN' AND @ticket_status = 'IN_REVIEW')
        OR (@current_ticket_status = 'IN_REVIEW' AND @ticket_status IN ('RESOLVED','CLOSED'))
    )
    BEGIN
        ;THROW 51335, 'Invalid concern ticket status transition.', 1;
    END;

    UPDATE dbo.grade_concern_tickets
    SET ticket_status = @ticket_status,
        staff_response = COALESCE(@staff_response, staff_response),
        assigned_to = COALESCE(@assigned_to, assigned_to),
        resolved_at_utc = CASE WHEN @ticket_status IN ('RESOLVED','CLOSED') THEN SYSUTCDATETIME() ELSE resolved_at_utc END
    WHERE ticket_id = @ticket_id;

    DECLARE @v_target NVARCHAR(100);
    DECLARE @v_details NVARCHAR(MAX);
    SET @v_target = CAST(@ticket_id AS NVARCHAR(100));
    SET @v_details = N'{"ticket_status":"' + @ticket_status + N'"}';

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'CONCERN',
        @event_name = 'TICKET_UPDATED',
        @target_type = 'grade_concern_tickets',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = @v_details,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_UpdateGradeConcernTicket;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_CreateGradeConcernTicket;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_RevokeGradeSlip;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_IssueGradeSlip;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ApplyApprovedGradeChange;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_RecordGradeChangeDecision;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_CreateGradeChangeRequest;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SubmitGradeSheet;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveGradeDraft;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveGradeFormula;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveEnrollment;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveClassSection;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveSubject;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveAcademicTerm;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SaveAcademicDepartment;');
    }
};
