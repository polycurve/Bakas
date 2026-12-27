<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Batch E-2 finding 6: notification center last-seen marker.
 *
 * Adds users.notifications_last_seen_at_utc (nullable DATETIME2(6)) — the
 * per-user last-seen marker from which unread notifications are derived from
 * existing audit/ledger events. No new table (18-table cap preserved).
 * usp_MarkNotificationsRead (EXECUTE AS OWNER, caller transaction required)
 * stamps the marker and appends a NOTIFICATIONS_MARKED_READ audit row; it is
 * added to the provisioning grant gate (27 granted procedures, appender
 * still ungranted).
 */
return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::selectOne(
            "SELECT COUNT(*) AS c FROM sys.columns WHERE object_id = OBJECT_ID('dbo.users') AND name = 'notifications_last_seen_at_utc'"
        );

        if ((int) ($exists->c ?? 0) === 0) {
            DB::statement('ALTER TABLE dbo.users ADD notifications_last_seen_at_utc DATETIME2(6) NULL');
        }

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_MarkNotificationsRead
    @actor_user_id BIGINT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_MarkNotificationsRead requires a caller-owned transaction.', 1;
    END;

    DECLARE @audit_id BIGINT;

    IF NOT EXISTS (
        SELECT 1
        FROM dbo.users
        WHERE user_id = @actor_user_id AND is_active = 1
    )
    BEGIN
        ;THROW 51301, 'Actor is not an active authorized user for this action.', 1;
    END;

    UPDATE dbo.users
    SET notifications_last_seen_at_utc = SYSUTCDATETIME()
    WHERE user_id = @actor_user_id;

    DECLARE @v_target NVARCHAR(100);
    SET @v_target = CAST(@actor_user_id AS NVARCHAR(100));

    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'NOTIFICATION',
        @event_name = 'NOTIFICATIONS_MARKED_READ',
        @target_type = 'users',
        @target_id = @v_target,
        @result = 'SUCCESS',
        @details_json = N'{"channel":"in_app"}',
        @audit_log_id = @audit_id OUTPUT;
END
SQL);
    }

    public function down(): void
    {
        // CREATE OR ALTER procedure replacement; earlier migrations own rollback drops.
    }
};
