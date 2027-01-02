<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TOTP action-hash binding on GRADE_CHANGE_APPROVED:
 * - usp_RecordGradeChangeDecision rejects a caller-supplied @totp_action_hash
 *   that does not match the authoritatively computed BAKAS-TOTP-ACTION-V1 hash
 *   (THROW 51354), instead of silently overwriting it.
 * - The APPROVE ledger payload must carry the same totp_action_hash
 *   (THROW 51355), binding the sealed GRADE_CHANGE_APPROVED event to the TOTP
 *   attestation recorded on the approval row.
 * No table/column change: the hash lives inside the signed canonical event
 * payload. Historical GRADE_CHANGE_APPROVED events are left unchanged (no
 * backfill; their payloads have no totp_action_hash field).
 */
return new class extends Migration
{
    public function up(): void
    {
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
    -- hash is computed here authoritatively. A caller-supplied hash (used to
    -- bind the GRADE_CHANGE_APPROVED ledger payload) must match it, and the
    -- APPROVE ledger payload must carry the same hash; mismatches are rejected.
    DECLARE @computed_totp_action_hash BINARY(32);
    SET @computed_totp_action_hash = HASHBYTES('SHA2_256', CAST(CONCAT(
        'BAKAS-TOTP-ACTION-V1|', @actor_user_id, '|', @change_request_id, '|', @grade_entry_id, '|',
        @expected_role, '|', @expected_step, '|', @decision, '|',
        @old_mark_type, '|', CONVERT(VARCHAR(40), @old_percentage_raw), '|', CONVERT(VARCHAR(40), @old_percentage_normalized), '|', CONVERT(VARCHAR(40), @old_grade), '|',
        @proposed_mark_type, '|', CONVERT(VARCHAR(40), @proposed_percentage_raw), '|', CONVERT(VARCHAR(40), @proposed_percentage_normalized), '|', CONVERT(VARCHAR(40), @proposed_grade), '|',
        CONVERT(VARCHAR(33), @totp_verified_at_utc, 121)
    ) AS VARBINARY(MAX)));

    IF @totp_action_hash IS NOT NULL AND @totp_action_hash <> @computed_totp_action_hash
    BEGIN
        ;THROW 51354, 'TOTP action hash does not match the decision action.', 1;
    END;

    SET @totp_action_hash = @computed_totp_action_hash;

    IF @decision = 'APPROVE'
    BEGIN
        DECLARE @payload_totp_action_hash NVARCHAR(100);
        SET @payload_totp_action_hash = JSON_VALUE(
            CONVERT(NVARCHAR(MAX), CONVERT(VARCHAR(MAX), CONVERT(VARBINARY(MAX), @canonical_event_bytes_hex, 1))),
            '$.payload.totp_action_hash'
        );

        IF @payload_totp_action_hash IS NULL
           OR LOWER(@payload_totp_action_hash) <> '0x' + LOWER(CONVERT(VARCHAR(64), @computed_totp_action_hash, 2))
        BEGIN
            ;THROW 51355, 'GRADE_CHANGE_APPROVED ledger payload must bind the matching TOTP action hash.', 1;
        END;
    END;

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
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
