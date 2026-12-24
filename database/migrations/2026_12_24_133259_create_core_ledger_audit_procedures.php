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
CREATE OR ALTER PROCEDURE dbo.usp_AppendLedgerEvent
    @event_id UNIQUEIDENTIFIER,
    @event_type VARCHAR(40),
    @aggregate_type VARCHAR(30),
    @aggregate_id BIGINT,
    @actor_user_id BIGINT,
    @recorded_at_utc DATETIME2(6),
    @canonical_event_bytes VARBINARY(MAX),
    @entry_hash BINARY(32),
    @key_version VARCHAR(30),
    @expected_previous_sequence BIGINT,
    @sequence_no BIGINT OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51005, 'usp_AppendLedgerEvent must run inside a caller-owned transaction.', 1;
    END;

    IF @event_id IS NULL
        OR @event_type IS NULL OR LEN(LTRIM(RTRIM(@event_type))) = 0
        OR @aggregate_type IS NULL OR LEN(LTRIM(RTRIM(@aggregate_type))) = 0
        OR @aggregate_id IS NULL
        OR @actor_user_id IS NULL
        OR @recorded_at_utc IS NULL
        OR @canonical_event_bytes IS NULL OR DATALENGTH(@canonical_event_bytes) = 0
        OR @entry_hash IS NULL OR DATALENGTH(@entry_hash) <> 32
        OR @key_version IS NULL OR LEN(LTRIM(RTRIM(@key_version))) = 0
        OR @expected_previous_sequence IS NULL
    BEGIN
        ;THROW 51001, 'usp_AppendLedgerEvent received invalid or missing required parameters.', 1;
    END;

    IF EXISTS (SELECT 1 FROM dbo.grade_ledger WHERE event_id = @event_id)
    BEGIN
        ;THROW 51002, 'Ledger event_id already exists.', 1;
    END;

    DECLARE @last_sequence BIGINT;
    DECLARE @last_hash BINARY(32);

    SELECT @last_sequence = last_sequence,
           @last_hash = last_hash
    FROM dbo.ledger_head WITH (UPDLOCK, HOLDLOCK)
    WHERE head_id = 1;

    IF @last_sequence IS NULL
    BEGIN
        ;THROW 51003, 'ledger_head singleton row is missing.', 1;
    END;

    IF @last_sequence <> @expected_previous_sequence
    BEGIN
        ;THROW 51004, 'Ledger head changed concurrently; re-read ledger_head and retry.', 1;
    END;

    SET @sequence_no = @last_sequence + 1;

    INSERT INTO dbo.grade_ledger (
        sequence_no,
        event_id,
        event_type,
        aggregate_type,
        aggregate_id,
        actor_user_id,
        recorded_at_utc,
        previous_hash,
        canonical_event_bytes,
        entry_hash,
        key_version
    )
    VALUES (
        @sequence_no,
        @event_id,
        @event_type,
        @aggregate_type,
        @aggregate_id,
        @actor_user_id,
        @recorded_at_utc,
        @last_hash,
        @canonical_event_bytes,
        @entry_hash,
        @key_version
    );

    UPDATE dbo.ledger_head
    SET last_sequence = @sequence_no,
        last_hash = @entry_hash,
        updated_at_utc = SYSUTCDATETIME()
    WHERE head_id = 1;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_AppendAuditLog
    @actor_user_id BIGINT = NULL,
    @event_category VARCHAR(30),
    @event_name VARCHAR(80),
    @target_type VARCHAR(40) = NULL,
    @target_id NVARCHAR(100) = NULL,
    @result VARCHAR(16),
    @ip_address VARCHAR(45) = NULL,
    @user_agent NVARCHAR(512) = NULL,
    @correlation_id UNIQUEIDENTIFIER = NULL,
    @details_json NVARCHAR(MAX) = NULL,
    @audit_log_id BIGINT OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @event_category IS NULL OR LEN(LTRIM(RTRIM(@event_category))) = 0
        OR @event_name IS NULL OR LEN(LTRIM(RTRIM(@event_name))) = 0
        OR @result IS NULL OR LEN(LTRIM(RTRIM(@result))) = 0
    BEGIN
        ;THROW 51011, 'usp_AppendAuditLog received invalid or missing required parameters.', 1;
    END;

    IF @details_json IS NOT NULL AND ISJSON(@details_json) <> 1
    BEGIN
        ;THROW 51012, 'usp_AppendAuditLog details_json must be valid JSON.', 1;
    END;

    DECLARE @forbidden_keys TABLE (sensitive_key NVARCHAR(64) NOT NULL PRIMARY KEY);
    INSERT INTO @forbidden_keys (sensitive_key)
    VALUES
        (N'password'),
        (N'totp'),
        (N'totp_code'),
        (N'secret'),
        (N'two_factor_secret'),
        (N'two_factor_recovery_codes'),
        (N'recovery_code'),
        (N'recovery_codes'),
        (N'private_key'),
        (N'session_token'),
        (N'session_id'),
        (N'verification_token'),
        (N'raw_token');

    IF @details_json IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM @forbidden_keys AS f
            WHERE @details_json LIKE N'%"' + f.sensitive_key + N'"%'
        )
    BEGIN
        ;THROW 51013, 'usp_AppendAuditLog details_json contains a forbidden sensitive key; redact before logging.', 1;
    END;

    IF @correlation_id IS NULL
    BEGIN
        SET @correlation_id = NEWID();
    END;

    INSERT INTO dbo.audit_logs (
        actor_user_id,
        event_category,
        event_name,
        target_type,
        target_id,
        result,
        ip_address,
        user_agent,
        correlation_id,
        details_json,
        occurred_at_utc
    )
    VALUES (
        @actor_user_id,
        @event_category,
        @event_name,
        @target_type,
        @target_id,
        @result,
        @ip_address,
        @user_agent,
        @correlation_id,
        @details_json,
        SYSUTCDATETIME()
    );

    SET @audit_log_id = SCOPE_IDENTITY();
END
SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_AppendAuditLog;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_AppendLedgerEvent;');
    }
};
