<?php

namespace App\Support\Evidence;

use Illuminate\Support\Facades\DB;

/**
 * Derives evidence scan/quarantine state from append-only audit events.
 *
 * No mutable scan-status column exists: every upload/rescan/override appends
 * an audit row (`EVIDENCE_SCAN_CLEAN`, `EVIDENCE_QUARANTINED`,
 * `EVIDENCE_OVERRIDE_RECORDED`, or `EVIDENCE_SCAN_REJECTED` failure), and the
 * current state is the latest successful event per request. Absence of a
 * clean-scan event for an uploaded file always fails closed as UNSCANNED, so
 * legacy rows uploaded before this feature are quarantined too.
 */
class EvidenceScanState
{
    public const CLEAN = 'CLEAN';

    public const UNSCANNED = 'UNSCANNED';

    /**
     * @return array{
     *     has_file: bool,
     *     scan_status: string|null,
     *     download_allowed: bool,
     *     override: array{audit_log_id: int, reason: string, occurred_at_utc: string, actor_user_id: int}|null,
     *     scanned_at_utc: string|null,
     *     quarantined_at_utc: string|null
     * }
     */
    public function forRequest(int $changeRequestId, ?string $evidenceReference): array
    {
        $hasFile = is_string($evidenceReference) && str_starts_with($evidenceReference, 'ev1:');

        $state = [
            'has_file' => $hasFile,
            'scan_status' => null,
            'download_allowed' => false,
            'override' => null,
            'scanned_at_utc' => null,
            'quarantined_at_utc' => null,
        ];

        if (! $hasFile) {
            return $state;
        }

        $events = DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.user_id', '=', 'a.actor_user_id')
            ->where('a.target_type', 'grade_change_requests')
            ->where('a.target_id', (string) $changeRequestId)
            ->whereIn('a.event_name', [
                'EVIDENCE_SCAN_CLEAN',
                'EVIDENCE_QUARANTINED',
                'EVIDENCE_OVERRIDE_RECORDED',
            ])
            ->where('a.result', 'SUCCESS')
            ->orderByDesc('a.audit_log_id')
            ->get([
                'a.audit_log_id',
                'a.event_name',
                'a.actor_user_id',
                'a.details_json',
                'a.occurred_at_utc',
                'u.role_code',
            ]);

        $scanStatus = null;

        foreach ($events as $event) {
            if ($event->event_name === 'EVIDENCE_SCAN_CLEAN' && $scanStatus === null) {
                $scanStatus = self::CLEAN;
                $state['scanned_at_utc'] = $event->occurred_at_utc;
            } elseif ($event->event_name === 'EVIDENCE_QUARANTINED' && $scanStatus === null) {
                $scanStatus = self::UNSCANNED;
                $state['quarantined_at_utc'] = $event->occurred_at_utc;
            } elseif (
                $event->event_name === 'EVIDENCE_OVERRIDE_RECORDED'
                && $state['override'] === null
                && $event->role_code === 'REGISTRAR'
            ) {
                $details = json_decode((string) $event->details_json, true);
                $reason = is_array($details) ? trim((string) ($details['reason'] ?? '')) : '';

                if ($reason !== '') {
                    $state['override'] = [
                        'audit_log_id' => (int) $event->audit_log_id,
                        'reason' => $reason,
                        'occurred_at_utc' => (string) $event->occurred_at_utc,
                        'actor_user_id' => (int) $event->actor_user_id,
                    ];
                }
            }
        }

        $state['scan_status'] = $scanStatus ?? self::UNSCANNED;
        $state['download_allowed'] = $state['scan_status'] === self::CLEAN || $state['override'] !== null;

        return $state;
    }
}
