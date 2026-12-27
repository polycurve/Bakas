<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batch E-2 finding 5: slip PDF completeness on re-download.
 *
 * Adds verification_token_ciphertext (nullable NVARCHAR(2000)) so an issued
 * slip's verify URL + QR can be rendered again on authorized re-downloads.
 * Only the Laravel-encrypted token is stored; the raw verification token is
 * never stored in plaintext (the sha256 hash column remains the lookup key).
 * usp_IssueGradeSlip gains an optional @verification_token_ciphertext
 * parameter (default NULL, backward compatible with direct callers).
 * No new table; protected procedures unchanged (27 total / 26 granted).
 */
return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::selectOne(
            "SELECT COUNT(*) AS c FROM sys.columns WHERE object_id = OBJECT_ID('dbo.grade_slips') AND name = 'verification_token_ciphertext'"
        );

        if ((int) ($exists->c ?? 0) === 0) {
            DB::statement('ALTER TABLE dbo.grade_slips ADD verification_token_ciphertext NVARCHAR(2000) NULL');
        }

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
    @grade_slip_id BIGINT = NULL OUTPUT,
    @verification_token_ciphertext NVARCHAR(MAX) = NULL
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
        verification_token_ciphertext,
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
        @verification_token_ciphertext,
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
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
