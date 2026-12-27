<?php

namespace App\Http\Controllers;

use App\Support\Notifications\UserNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class NotificationController extends Controller
{
    public function __construct(private readonly UserNotifications $notifications) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $summary = $this->notifications->forUser($user);

        // Queued email mirrors are opt-in (default off). Failures here never
        // break the in-app list.
        try {
            $this->notifications->sendNewNotificationEmails($user);
        } catch (Throwable) {
            // In-app notifications remain the source of truth.
        }

        return view('notifications.index', [
            'items' => $summary['items'],
            'unreadCount' => $summary['unread_count'],
            'lastSeenAtUtc' => $summary['last_seen_at_utc'],
        ]);
    }

    public function markRead(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            DB::statement('EXEC dbo.usp_MarkNotificationsRead @actor_user_id = ?', [
                $request->user()->user_id,
            ]);
        });

        return back()->with('status', 'Notifications marked as read.');
    }
}
