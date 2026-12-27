<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batch E-1 finding 2: single active formula per section (atomic deactivation)
 * and locked_at_utc stamped when a draft references a formula version.
 */
return new class extends Migration
{
    public function up(): void
    {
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

    IF @is_active = 1
    BEGIN
        UPDATE dbo.grade_formula_versions
        SET is_active = 0,
            updated_at_utc = SYSUTCDATETIME()
        WHERE section_id = @section_id
          AND is_active = 1
          AND formula_version_id <> @formula_version_id;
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

    IF @formula_version_id IS NOT NULL
    BEGIN
        UPDATE dbo.grade_formula_versions
        SET locked_at_utc = COALESCE(locked_at_utc, SYSUTCDATETIME()),
            updated_at_utc = SYSUTCDATETIME()
        WHERE formula_version_id = @formula_version_id
          AND locked_at_utc IS NULL;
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
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
