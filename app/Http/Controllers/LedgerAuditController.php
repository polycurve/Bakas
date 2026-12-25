<?php

namespace App\Http\Controllers;

use App\Support\Ledger\LedgerVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LedgerAuditController extends Controller
{
    public function verify(Request $request, LedgerVerifier $verifier): View
    {
        return view('ledger.verify', ['report' => $verifier->report()]);
    }

    /**
     * Auditor read-only redacted security event view: IP addresses are
     * masked; user agents and details_json are deliberately not exposed.
     */
    public function securityEvents(Request $request): View
    {
        $events = DB::table('audit_logs')
            ->select([
                'audit_log_id',
                'occurred_at_utc',
                'event_category',
                'event_name',
                'target_type',
                'target_id',
                'result',
                'actor_user_id',
                'ip_address',
            ])
            ->orderByDesc('occurred_at_utc')
            ->orderByDesc('audit_log_id')
            ->paginate(50);

        foreach ($events as $event) {
            if (is_string($event->ip_address) && $event->ip_address !== '') {
                $event->ip_address = preg_replace('/(\d+)$/', 'x', $event->ip_address) ?? 'redacted';
            }
        }

        return view('auditor.security-events', ['events' => $events]);
    }
}
