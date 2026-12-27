<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batch E-3 ledger concurrency race fix (defense in depth).
 *
 * usp_AppendLedgerEvent now validates the signed envelope against the
 * position/identity it is about to assign under the ledger_head lock:
 * sequence_no must equal the assigned sequence, and event_id, event_type,
 * aggregate_type/id, actor_user_id, key_version and schema_version must
 * match the call parameters. A mismatch fails closed with the existing
 * retryable 51004 concurrent error and appends nothing, so an envelope built
 * from a stale unlocked ledger_head read can never be appended at a position
 * it does not claim. Envelope builders additionally lock ledger_head
 * (UPDLOCK, HOLDLOCK) before building envelopes. CREATE OR ALTER only:
 * procedure/table/grant counts unchanged (28 / 27, appender still ungranted).
 */
return new class extends Migration
{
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

    -- Defense in depth (Batch E-3 race fix): the signed envelope must claim
    -- exactly the position and identity this append will assign. A mismatched
    -- envelope (built from a stale unlocked ledger_head read elsewhere) fails
    -- closed with the retryable concurrent error instead of corrupting the
    -- chain. Previous-hash binding remains via the HMAC entry hash, which is
    -- recomputed by verifiers from the stored previous entry hash.
    DECLARE @envelope_json NVARCHAR(MAX) = CAST(CAST(@canonical_event_bytes AS VARCHAR(MAX)) AS NVARCHAR(MAX));

    IF TRY_CAST(JSON_VALUE(@envelope_json, '$.sequence_no') AS BIGINT) IS NULL
       OR TRY_CAST(JSON_VALUE(@envelope_json, '$.sequence_no') AS BIGINT) <> @sequence_no
       OR LOWER(JSON_VALUE(@envelope_json, '$.event_id')) <> LOWER(CAST(@event_id AS NVARCHAR(36)))
       OR JSON_VALUE(@envelope_json, '$.event_type') <> @event_type
       OR JSON_VALUE(@envelope_json, '$.aggregate_type') <> @aggregate_type
       OR TRY_CAST(JSON_VALUE(@envelope_json, '$.aggregate_id') AS BIGINT) <> @aggregate_id
       OR TRY_CAST(JSON_VALUE(@envelope_json, '$.actor_user_id') AS BIGINT) <> @actor_user_id
       OR JSON_VALUE(@envelope_json, '$.key_version') <> @key_version
       OR JSON_VALUE(@envelope_json, '$.schema_version') <> 'BAKAS-LEDGER-EVENT-V1'
    BEGIN
        ;THROW 51004, 'Ledger head changed concurrently; re-read ledger_head and retry.', 1;
    END;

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
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
