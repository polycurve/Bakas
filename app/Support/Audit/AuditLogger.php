<?php

namespace App\Support\Audit;

use Illuminate\Support\Facades\DB;

class AuditLogger
{
    /**
     * Append a durable audit event through the owner-executed
     * dbo.usp_AppendAuditLog procedure.
     *
     * IP address and user agent are captured from the current HTTP request
     * automatically when not supplied explicitly; the procedure generates a
     * correlation id when none is given.
     *
     * Never pass passwords, TOTP codes, recovery codes, private keys, full
     * session ids or raw verification tokens in $details; the procedure
     * rejects a conservative sensitive-key list.
     *
     * @param  array<string, mixed>|null  $details
     */
    public function log(
        ?int $actorUserId,
        string $category,
        string $eventName,
        ?string $targetType = null,
        ?string $targetId = null,
        string $result = 'SUCCESS',
        ?array $details = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $correlationId = null,
    ): int {
        if (app()->bound('request')) {
            $request = request();

            if ($ipAddress === null) {
                $ipAddress = $request->ip();
            }

            if ($userAgent === null) {
                $agent = $request->userAgent();
                $userAgent = is_string($agent) && $agent !== '' ? substr($agent, 0, 512) : null;
            }
        }

        $rows = DB::select(
            'DECLARE @id BIGINT;
             EXEC dbo.usp_AppendAuditLog
                @actor_user_id = ?, @event_category = ?, @event_name = ?,
                @target_type = ?, @target_id = ?, @result = ?,
                @ip_address = ?, @user_agent = ?, @correlation_id = ?,
                @details_json = ?, @audit_log_id = @id OUTPUT;
             SELECT @id AS audit_log_id;',
            [
                $actorUserId,
                $category,
                $eventName,
                $targetType,
                $targetId,
                $result,
                $ipAddress,
                $userAgent,
                $correlationId,
                $details === null ? null : json_encode($details, JSON_THROW_ON_ERROR),
            ]
        );

        return (int) $rows[0]->audit_log_id;
    }
}
