<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batch C-1: Excel Gradebook — Formula V2 (WEIGHTED_COMPONENTS_V2),
 * incomplete v2 drafts, explicit formula activation-only mode for draft
 * upgrades, and T-SQL ITEMS_V1 recomputation parity inside usp_SubmitGradeSheet.
 *
 * CREATE OR ALTER only: 18 tables, 28 procedures, 27 procedure grants + 1
 * sequence grant (seq_grade_slip_id). Legacy v1 formulas/entries remain intact.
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
    @formula_version_id BIGINT = NULL OUTPUT,
    @activate_only BIT = 0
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
    DECLARE @formula_section BIGINT;
    DECLARE @formula_type VARCHAR(40);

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

    IF @activate_only = 1
    BEGIN
        IF @formula_version_id IS NULL OR @is_active <> 1
        BEGIN
            ;THROW 51305, 'Activation-only mode requires an existing formula_version_id and is_active = 1.', 1;
        END;

        SELECT @formula_section = section_id
        FROM dbo.grade_formula_versions
        WHERE formula_version_id = @formula_version_id;

        IF @formula_section IS NULL OR @formula_section <> @section_id
        BEGIN
            ;THROW 51309, 'Formula version does not belong to this section.', 1;
        END;

        IF EXISTS (
            SELECT 1
            FROM dbo.grade_entries AS ge
            INNER JOIN dbo.enrollments AS e ON ge.enrollment_id = e.enrollment_id
            WHERE e.section_id = @section_id
              AND ge.entry_state = 'DRAFT'
              AND ge.formula_version_id <> @formula_version_id
        )
        BEGIN
            ;THROW 51306, 'Cannot activate a formula version while draft grades reference another version.', 1;
        END;

        UPDATE dbo.grade_formula_versions
        SET is_active = 0,
            updated_at_utc = SYSUTCDATETIME()
        WHERE section_id = @section_id
          AND is_active = 1
          AND formula_version_id <> @formula_version_id;

        UPDATE dbo.grade_formula_versions
        SET is_active = 1,
            updated_at_utc = SYSUTCDATETIME()
        WHERE formula_version_id = @formula_version_id;

        DECLARE @act_target NVARCHAR(100) = CAST(@formula_version_id AS NVARCHAR(100));
        DECLARE @act_details NVARCHAR(MAX) = N'{"version_no":' + CAST(@version_no AS NVARCHAR(10)) + N',"activate_only":true}';

        EXEC dbo.usp_AppendAuditLog
            @actor_user_id = @actor_user_id,
            @event_category = 'GRADE',
            @event_name = 'FORMULA_ACTIVATED',
            @target_type = 'grade_formula_versions',
            @target_id = @act_target,
            @result = 'SUCCESS',
            @details_json = @act_details,
            @audit_log_id = @audit_id OUTPUT;

        RETURN;
    END;

    IF ISJSON(@definition_json) <> 1
    BEGIN
        ;THROW 51305, 'Formula definition must be valid JSON.', 1;
    END;

    SET @formula_type = JSON_VALUE(@definition_json, '$.formula_type');

    IF @formula_type IS NULL OR @formula_type NOT IN ('WEIGHTED_COMPONENTS', 'WEIGHTED_COMPONENTS_V2')
    BEGIN
        ;THROW 51305, 'Formula type must be WEIGHTED_COMPONENTS or WEIGHTED_COMPONENTS_V2.', 1;
    END;

    DECLARE @definition_hash_computed BINARY(32);
    DECLARE @definition_hash_supplied BINARY(32);

    SET @definition_hash_computed = HASHBYTES('SHA2_256', CAST(@definition_json AS VARBINARY(MAX)));
    SET @definition_hash_supplied = TRY_CONVERT(BINARY(32), @definition_hash_hex, 1);

    IF @definition_hash_supplied IS NULL OR @definition_hash_supplied <> @definition_hash_computed
    BEGIN
        ;THROW 51350, 'Formula definition hash does not match the definition.', 1;
    END;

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
    DECLARE @formula_def_json NVARCHAR(MAX);
    DECLARE @formula_type VARCHAR(40);
    DECLARE @enrollment_section BIGINT;
    DECLARE @section_status VARCHAR(16);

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
           @enrollment_section = cs.section_id,
           @section_status = cs.section_status
    FROM dbo.enrollments AS e
    INNER JOIN dbo.class_sections AS cs ON e.section_id = cs.section_id
    WHERE e.enrollment_id = @enrollment_id;

    IF @section_instructor IS NULL OR @section_instructor <> @actor_user_id
    BEGIN
        ;THROW 51307, 'Actor is not the assigned instructor for this enrollment.', 1;
    END;

    IF @section_status IS NULL OR @section_status <> 'OPEN' OR EXISTS (
        SELECT 1
        FROM dbo.grade_entries AS ge_locked
        INNER JOIN dbo.enrollments AS e_locked ON e_locked.enrollment_id = ge_locked.enrollment_id
        WHERE e_locked.section_id = @enrollment_section
          AND ge_locked.entry_state IN ('SUBMITTED','FINAL')
    )
    BEGIN
        ;THROW 51351, 'Section is locked: submitted grades can only change through the grade-change workflow.', 1;
    END;

    IF @formula_version_id IS NOT NULL
    BEGIN
        SELECT @formula_section = section_id,
               @formula_def_json = definition_json
        FROM dbo.grade_formula_versions
        WHERE formula_version_id = @formula_version_id;

        IF @formula_section IS NULL OR @formula_section <> @enrollment_section
        BEGIN
            ;THROW 51309, 'Formula version does not belong to this section.', 1;
        END;

        SET @formula_type = JSON_VALUE(@formula_def_json, '$.formula_type');
    END;

    IF @mark_type = 'NUMERIC'
       AND (@percentage_raw IS NULL OR @percentage_normalized IS NULL OR @seait_grade IS NULL)
    BEGIN
        IF @formula_type IS NULL
           OR @formula_type <> 'WEIGHTED_COMPONENTS_V2'
           OR NOT (@percentage_raw IS NULL AND @percentage_normalized IS NULL AND @seait_grade IS NULL)
        BEGIN
            ;THROW 51308, 'Incomplete numeric drafts are only allowed for WEIGHTED_COMPONENTS_V2 formulas.', 1;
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
    DECLARE @formula_version_id BIGINT;
    DECLARE @definition_json NVARCHAR(MAX);
    DECLARE @formula_type VARCHAR(40);
    DECLARE @calc_components TABLE (code NVARCHAR(30), max_score DECIMAL(38,16), weight_percent DECIMAL(38,16));
    DECLARE @calc_scores TABLE (code NVARCHAR(128), score_text NVARCHAR(MAX));
    DECLARE @comp_code NVARCHAR(30);
    DECLARE @comp_max DECIMAL(38,16);
    DECLARE @comp_weight DECIMAL(38,16);
    DECLARE @comp_score_text NVARCHAR(MAX);
    DECLARE @comp_score DECIMAL(38,16);
    DECLARE @raw_sum DECIMAL(38,16);
    DECLARE @v2_raw_sum DECIMAL(38,16);
    DECLARE @v2_weight_sum DECIMAL(18,8);
    DECLARE @v2_components TABLE (
        code NVARCHAR(30) NOT NULL,
        weight_percent DECIMAL(18,8) NULL,
        aggregation NVARCHAR(30) NULL,
        items_json NVARCHAR(MAX) NULL
    );
    DECLARE @v2_seen_items TABLE (code NVARCHAR(30) NOT NULL PRIMARY KEY);
    DECLARE @v2_def_items TABLE (code NVARCHAR(30) NOT NULL, max_score DECIMAL(18,8) NULL);
    DECLARE @v2_act_items TABLE (code NVARCHAR(128) NOT NULL, cell_json NVARCHAR(MAX) NULL);
    DECLARE @v2_total_items INT;
    DECLARE @v2_cat_code NVARCHAR(30);
    DECLARE @v2_cat_weight DECIMAL(18,8);
    DECLARE @v2_cat_agg NVARCHAR(30);
    DECLARE @v2_items_json NVARCHAR(MAX);
    DECLARE @v2_cat_path NVARCHAR(100);
    DECLARE @v2_cat_items_json NVARCHAR(MAX);
    DECLARE @v2_item_code NVARCHAR(30);
    DECLARE @v2_item_max DECIMAL(18,8);
    DECLARE @v2_cell_json NVARCHAR(MAX);
    DECLARE @v2_status NVARCHAR(20);
    DECLARE @v2_score_text NVARCHAR(MAX);
    DECLARE @v2_note NVARCHAR(MAX);
    DECLARE @v2_score DECIMAL(18,8);
    DECLARE @v2_cat_earned DECIMAL(18,8);
    DECLARE @v2_cat_possible DECIMAL(18,8);
    DECLARE @computed_raw DECIMAL(12,8);
    DECLARE @computed_normalized DECIMAL(5,1);
    DECLARE @computed_grade DECIMAL(2,1);
    DECLARE comp_cursor CURSOR LOCAL FAST_FORWARD FOR
        SELECT code, max_score, weight_percent FROM @calc_components;
    DECLARE v2_cat_cursor CURSOR LOCAL FAST_FORWARD FOR
        SELECT code, weight_percent, aggregation, items_json FROM @v2_components;
    DECLARE v2_item_cursor CURSOR LOCAL FAST_FORWARD FOR
        SELECT code, max_score FROM @v2_def_items;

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
               @db_row_version = row_version,
               @formula_version_id = formula_version_id
        FROM dbo.grade_entries WITH (UPDLOCK, HOLDLOCK)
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

        IF @mark_type_cur = 'NUMERIC'
        BEGIN
            IF @formula_version_id IS NULL
            BEGIN
                CLOSE entry_cursor;
                DEALLOCATE entry_cursor;
                ;THROW 51352, 'Grade entry has no formula version for recomputation.', 1;
            END;

            SELECT @definition_json = definition_json
            FROM dbo.grade_formula_versions
            WHERE formula_version_id = @formula_version_id;

            IF @definition_json IS NULL OR ISJSON(@definition_json) <> 1
            BEGIN
                CLOSE entry_cursor;
                DEALLOCATE entry_cursor;
                ;THROW 51352, 'Grade entry formula definition is missing for recomputation.', 1;
            END;

            SET @formula_type = JSON_VALUE(@definition_json, '$.formula_type');

            IF @formula_type = 'WEIGHTED_COMPONENTS'
            BEGIN
                DELETE FROM @calc_components;
                DELETE FROM @calc_scores;

                INSERT INTO @calc_components (code, max_score, weight_percent)
                SELECT code, TRY_CONVERT(DECIMAL(38,16), maximum_score), TRY_CONVERT(DECIMAL(38,16), weight_percent)
                FROM OPENJSON(@definition_json, '$.components')
                WITH (
                    code NVARCHAR(30) '$.code',
                    maximum_score NVARCHAR(30) '$.maximum_score',
                    weight_percent NVARCHAR(30) '$.weight_percent'
                );

                IF NOT EXISTS (SELECT 1 FROM @calc_components)
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51352, 'Grade entry formula has no components for recomputation.', 1;
                END;

                IF @component_scores_json IS NULL OR ISJSON(@component_scores_json) <> 1
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51353, 'Grade entry component scores are missing for recomputation.', 1;
                END;

                INSERT INTO @calc_scores (code, score_text)
                SELECT [key], [value] FROM OPENJSON(@component_scores_json);

                SET @raw_sum = 0;
                OPEN comp_cursor;
                FETCH NEXT FROM comp_cursor INTO @comp_code, @comp_max, @comp_weight;

                WHILE @@FETCH_STATUS = 0
                BEGIN
                    SET @comp_score_text = NULL;
                    SELECT @comp_score_text = score_text FROM @calc_scores WHERE code = @comp_code;

                    IF @comp_score_text IS NULL OR LTRIM(RTRIM(@comp_score_text)) = ''
                    BEGIN
                        CLOSE comp_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'Component score is missing for formula recomputation.', 1;
                    END;

                    SET @comp_score = TRY_CONVERT(DECIMAL(38,16), @comp_score_text);

                    IF @comp_score IS NULL OR @comp_max IS NULL OR @comp_weight IS NULL OR @comp_max <= 0
                    BEGIN
                        CLOSE comp_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'Component score or formula value is invalid for recomputation.', 1;
                    END;

                    IF @comp_score < 0 OR @comp_score > @comp_max
                    BEGIN
                        CLOSE comp_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'Component score is outside the allowed range for recomputation.', 1;
                    END;

                    SET @raw_sum = @raw_sum + ((@comp_score / @comp_max) * @comp_weight);
                    FETCH NEXT FROM comp_cursor INTO @comp_code, @comp_max, @comp_weight;
                END;

                CLOSE comp_cursor;
                SET @computed_raw = CAST(@raw_sum AS DECIMAL(12,8));
            END
            ELSE IF @formula_type = 'WEIGHTED_COMPONENTS_V2'
            BEGIN
                IF ISNULL(JSON_VALUE(@definition_json, '$.aggregation_default'), 'TOTAL_POINTS') <> 'TOTAL_POINTS'
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51352, 'Unsupported aggregation type for V2 recomputation.', 1;
                END;

                IF @component_scores_json IS NULL OR ISJSON(@component_scores_json) <> 1
                   OR ISNULL(JSON_VALUE(@component_scores_json, '$.schema'), '') <> 'ITEMS_V1'
                   OR JSON_QUERY(@component_scores_json, '$.categories') IS NULL
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51353, 'Grade entry ITEMS_V1 payload is missing or invalid for recomputation.', 1;
                END;

                DELETE FROM @v2_components;
                DELETE FROM @v2_seen_items;

                INSERT INTO @v2_components (code, weight_percent, aggregation, items_json)
                SELECT
                    code,
                    TRY_CONVERT(DECIMAL(18,8), weight_percent),
                    aggregation,
                    items_json
                FROM OPENJSON(@definition_json, '$.components')
                WITH (
                    code NVARCHAR(30) '$.code',
                    weight_percent NVARCHAR(30) '$.weight_percent',
                    aggregation NVARCHAR(30) '$.aggregation',
                    items_json NVARCHAR(MAX) '$.items' AS JSON
                );

                IF (SELECT COUNT(*) FROM @v2_components) = 0
                   OR (SELECT COUNT(*) FROM @v2_components) > 20
                   OR (SELECT COUNT(DISTINCT code) FROM @v2_components) <> (SELECT COUNT(*) FROM @v2_components)
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51352, 'V2 formula component list is invalid for recomputation.', 1;
                END;

                IF EXISTS (
                    SELECT 1 FROM OPENJSON(@component_scores_json, '$.categories') AS actual_cat
                    WHERE NOT EXISTS (
                        SELECT 1 FROM @v2_components AS def_cat
                        WHERE def_cat.code COLLATE Latin1_General_BIN2 = actual_cat.[key]
                    )
                )
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51353, 'ITEMS_V1 payload contains an unknown category for recomputation.', 1;
                END;

                SET @v2_raw_sum = 0;
                SET @v2_weight_sum = 0;
                SET @v2_total_items = 0;

                OPEN v2_cat_cursor;
                FETCH NEXT FROM v2_cat_cursor INTO @v2_cat_code, @v2_cat_weight, @v2_cat_agg, @v2_items_json;

                WHILE @@FETCH_STATUS = 0
                BEGIN
                    IF @v2_cat_code IS NULL OR LEN(@v2_cat_code) = 0
                       OR PATINDEX('%[^A-Z0-9_]%', @v2_cat_code) > 0
                       OR @v2_cat_weight IS NULL OR @v2_cat_weight <= 0 OR @v2_cat_weight > 100
                       OR ISNULL(@v2_cat_agg, 'TOTAL_POINTS') <> 'TOTAL_POINTS'
                       OR @v2_items_json IS NULL OR ISJSON(@v2_items_json) <> 1
                    BEGIN
                        CLOSE v2_cat_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51352, 'V2 formula component definition is invalid for recomputation.', 1;
                    END;

                    SET @v2_weight_sum = @v2_weight_sum + @v2_cat_weight;
                    SET @v2_cat_path = N'$.categories."' + @v2_cat_code + N'".items';
                    SET @v2_cat_items_json = JSON_QUERY(@component_scores_json, @v2_cat_path);

                    IF @v2_cat_items_json IS NULL OR ISJSON(@v2_cat_items_json) <> 1
                    BEGIN
                        CLOSE v2_cat_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'ITEMS_V1 payload is missing items for a formula category.', 1;
                    END;

                    DELETE FROM @v2_def_items;
                    DELETE FROM @v2_act_items;

                    INSERT INTO @v2_def_items (code, max_score)
                    SELECT code, TRY_CONVERT(DECIMAL(18,8), maximum_score)
                    FROM OPENJSON(@v2_items_json)
                    WITH (
                        code NVARCHAR(30) '$.code',
                        maximum_score NVARCHAR(30) '$.maximum_score'
                    );

                    IF NOT EXISTS (SELECT 1 FROM @v2_def_items)
                    BEGIN
                        CLOSE v2_cat_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51352, 'V2 formula category has no items for recomputation.', 1;
                    END;

                    INSERT INTO @v2_act_items (code, cell_json)
                    SELECT [key], [value] FROM OPENJSON(@v2_cat_items_json);

                    IF EXISTS (
                        SELECT 1 FROM @v2_act_items AS ai
                        WHERE NOT EXISTS (
                            SELECT 1 FROM @v2_def_items AS di
                            WHERE di.code COLLATE Latin1_General_BIN2 = ai.code COLLATE Latin1_General_BIN2
                        )
                    )
                    BEGIN
                        CLOSE v2_cat_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'ITEMS_V1 payload contains an unknown item code for recomputation.', 1;
                    END;

                    SET @v2_cat_earned = 0;
                    SET @v2_cat_possible = 0;

                    OPEN v2_item_cursor;
                    FETCH NEXT FROM v2_item_cursor INTO @v2_item_code, @v2_item_max;

                    WHILE @@FETCH_STATUS = 0
                    BEGIN
                        IF @v2_item_code IS NULL OR LEN(@v2_item_code) = 0
                           OR PATINDEX('%[^A-Z0-9_]%', @v2_item_code) > 0
                           OR @v2_item_max IS NULL OR @v2_item_max <= 0
                           OR EXISTS (SELECT 1 FROM @v2_seen_items WHERE code = @v2_item_code)
                        BEGIN
                            CLOSE v2_item_cursor;
                            CLOSE v2_cat_cursor;
                            CLOSE entry_cursor;
                            DEALLOCATE entry_cursor;
                            ;THROW 51352, 'V2 formula item definition is invalid or duplicated for recomputation.', 1;
                        END;

                        SET @v2_total_items = @v2_total_items + 1;
                        IF @v2_total_items > 100
                        BEGIN
                            CLOSE v2_item_cursor;
                            CLOSE v2_cat_cursor;
                            CLOSE entry_cursor;
                            DEALLOCATE entry_cursor;
                            ;THROW 51352, 'V2 formula exceeds the 100-item cap for recomputation.', 1;
                        END;

                        INSERT INTO @v2_seen_items (code) VALUES (@v2_item_code);

                        SET @v2_cell_json = NULL;
                        SELECT @v2_cell_json = cell_json FROM @v2_act_items WHERE code = @v2_item_code;

                        IF @v2_cell_json IS NULL OR ISJSON(@v2_cell_json) <> 1
                        BEGIN
                            CLOSE v2_item_cursor;
                            CLOSE v2_cat_cursor;
                            CLOSE entry_cursor;
                            DEALLOCATE entry_cursor;
                            ;THROW 51353, 'Item cell is missing for V2 formula recomputation.', 1;
                        END;

                        SET @v2_status = UPPER(ISNULL(JSON_VALUE(@v2_cell_json, '$.status'), ''));
                        SET @v2_score_text = JSON_VALUE(@v2_cell_json, '$.score');
                        SET @v2_note = JSON_VALUE(@v2_cell_json, '$.note');

                        IF @v2_status = 'EXCUSED'
                        BEGIN
                            IF @v2_score_text IS NOT NULL OR JSON_QUERY(@v2_cell_json, '$.score') IS NOT NULL
                               OR LEN(ISNULL(@v2_note, N'')) > 200
                            BEGIN
                                CLOSE v2_item_cursor;
                                CLOSE v2_cat_cursor;
                                CLOSE entry_cursor;
                                DEALLOCATE entry_cursor;
                                ;THROW 51353, 'Excused item cell is invalid for V2 formula recomputation.', 1;
                            END;
                        END
                        ELSE IF @v2_status = 'SCORED'
                        BEGIN
                            IF @v2_score_text IS NULL OR LTRIM(RTRIM(@v2_score_text)) = ''
                               OR ISNULL(@v2_note, N'') <> N''
                            BEGIN
                                CLOSE v2_item_cursor;
                                CLOSE v2_cat_cursor;
                                CLOSE entry_cursor;
                                DEALLOCATE entry_cursor;
                                ;THROW 51353, 'Scored item cell is invalid for V2 formula recomputation.', 1;
                            END;

                            SET @v2_score = TRY_CONVERT(DECIMAL(18,8), @v2_score_text);

                            IF @v2_score IS NULL OR @v2_score < 0 OR @v2_score > @v2_item_max
                            BEGIN
                                CLOSE v2_item_cursor;
                                CLOSE v2_cat_cursor;
                                CLOSE entry_cursor;
                                DEALLOCATE entry_cursor;
                                ;THROW 51353, 'Item score is outside the allowed range for V2 recomputation.', 1;
                            END;

                            SET @v2_cat_earned = @v2_cat_earned + @v2_score;
                            SET @v2_cat_possible = @v2_cat_possible + @v2_item_max;
                        END
                        ELSE
                        BEGIN
                            CLOSE v2_item_cursor;
                            CLOSE v2_cat_cursor;
                            CLOSE entry_cursor;
                            DEALLOCATE entry_cursor;
                            ;THROW 51353, 'Unscored or missing item blocks V2 formula recomputation.', 1;
                        END;

                        FETCH NEXT FROM v2_item_cursor INTO @v2_item_code, @v2_item_max;
                    END;

                    CLOSE v2_item_cursor;

                    IF @v2_cat_possible <= 0
                    BEGIN
                        CLOSE v2_cat_cursor;
                        CLOSE entry_cursor;
                        DEALLOCATE entry_cursor;
                        ;THROW 51353, 'All-excused category cannot be computed during V2 submission.', 1;
                    END;

                    -- DECIMAL(18,8) / DECIMAL(18,8) yields DECIMAL(38,17) in SQL Server,
                    -- avoiding the 6-decimal truncation of DECIMAL(38,16) division.
                    SET @v2_raw_sum = @v2_raw_sum + ((@v2_cat_earned / @v2_cat_possible) * @v2_cat_weight);

                    FETCH NEXT FROM v2_cat_cursor INTO @v2_cat_code, @v2_cat_weight, @v2_cat_agg, @v2_items_json;
                END;

                CLOSE v2_cat_cursor;

                IF @v2_weight_sum <> 100
                BEGIN
                    CLOSE entry_cursor;
                    DEALLOCATE entry_cursor;
                    ;THROW 51352, 'V2 formula component weights must total 100.00.', 1;
                END;

                SET @computed_raw = CAST(@v2_raw_sum AS DECIMAL(12,8));
            END
            ELSE
            BEGIN
                CLOSE entry_cursor;
                DEALLOCATE entry_cursor;
                ;THROW 51352, 'Unsupported formula type for recomputation.', 1;
            END;

            IF @computed_raw < 0 OR @computed_raw > 100
            BEGIN
                CLOSE entry_cursor;
                DEALLOCATE entry_cursor;
                ;THROW 51353, 'Computed percentage is outside the allowed range.', 1;
            END;

            SET @computed_normalized = CAST(@computed_raw AS DECIMAL(5,1));
            SET @computed_grade = CASE
                WHEN @computed_normalized >= 99.4 THEN 1.0
                WHEN @computed_normalized >= 98.2 THEN 1.1
                WHEN @computed_normalized >= 96.9 THEN 1.2
                WHEN @computed_normalized >= 95.7 THEN 1.3
                WHEN @computed_normalized >= 94.4 THEN 1.4
                WHEN @computed_normalized >= 93.2 THEN 1.5
                WHEN @computed_normalized >= 91.9 THEN 1.6
                WHEN @computed_normalized >= 90.7 THEN 1.7
                WHEN @computed_normalized >= 89.4 THEN 1.8
                WHEN @computed_normalized >= 88.2 THEN 1.9
                WHEN @computed_normalized >= 86.9 THEN 2.0
                WHEN @computed_normalized >= 85.7 THEN 2.1
                WHEN @computed_normalized >= 84.4 THEN 2.2
                WHEN @computed_normalized >= 83.2 THEN 2.3
                WHEN @computed_normalized >= 81.9 THEN 2.4
                WHEN @computed_normalized >= 80.7 THEN 2.5
                WHEN @computed_normalized >= 79.4 THEN 2.6
                WHEN @computed_normalized >= 78.2 THEN 2.7
                WHEN @computed_normalized >= 76.9 THEN 2.8
                WHEN @computed_normalized >= 75.7 THEN 2.9
                WHEN @computed_normalized >= 75.0 THEN 3.0
                ELSE 5.0
            END;

            IF @percentage_raw IS NULL
               OR @percentage_normalized IS NULL
               OR @seait_grade IS NULL
               OR @percentage_raw <> @computed_raw
               OR @percentage_normalized <> @computed_normalized
               OR @seait_grade <> @computed_grade
            BEGIN
                CLOSE entry_cursor;
                DEALLOCATE entry_cursor;
                ;THROW 51351, 'Grade entry values do not match formula recomputation.', 1;
            END;

            SET @percentage_raw = @computed_raw;
            SET @percentage_normalized = @computed_normalized;
            SET @seait_grade = @computed_grade;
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

    UPDATE gfv
    SET locked_at_utc = COALESCE(gfv.locked_at_utc, SYSUTCDATETIME()),
        updated_at_utc = SYSUTCDATETIME()
    FROM dbo.grade_formula_versions AS gfv
    INNER JOIN dbo.grade_entries AS ge ON ge.formula_version_id = gfv.formula_version_id
    INNER JOIN @parsed_entries AS p ON p.grade_entry_id = ge.grade_entry_id
    WHERE gfv.locked_at_utc IS NULL;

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
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
