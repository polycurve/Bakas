<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionPolicy
{
    /**
     * Fail closed on every authenticated request: the session must carry an
     * explicit start time and matching account session epoch, and the live
     * account must still be active, free of a forced password change, and
     * (for staff) have confirmed TOTP enrollment. Enforces the 30-minute idle
     * timeout plus the non-sliding absolute lifetime (8h staff / 12h student).
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        $session = $request->session();

        $startedRaw = $session->get('auth.started_at');
        $epochRaw = $session->get('auth.session_epoch');
        $requiresTotp = $user->role_code !== 'STUDENT';

        if (
            ! $user->is_active
            || (bool) $user->must_change_password
            || ($requiresTotp && $user->two_factor_confirmed_at === null)
            || ! is_numeric($startedRaw)
            || ! is_numeric($epochRaw)
            || (int) $epochRaw !== (int) $user->session_epoch
        ) {
            $this->logoutAndInvalidate($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Your session is no longer valid. Please sign in again.',
            ]);
        }

        $now = time();
        $startedAt = (int) $startedRaw;
        $lastActivityRaw = $session->get('auth.last_activity_at');
        $lastActivity = is_numeric($lastActivityRaw) ? (int) $lastActivityRaw : $startedAt;

        $idleSeconds = (int) config('bakas.auth.idle_timeout_minutes', 30) * 60;
        $absoluteMinutes = $user->role_code === 'STUDENT'
            ? (int) config('bakas.auth.absolute_lifetime_minutes.student', 720)
            : (int) config('bakas.auth.absolute_lifetime_minutes.staff', 480);

        if (($now - $lastActivity) > $idleSeconds || ($now - $startedAt) > ($absoluteMinutes * 60)) {
            $this->logoutAndInvalidate($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Your session expired. Please sign in again.',
            ]);
        }

        $session->put('auth.last_activity_at', $now);

        return $next($request);
    }

    private function logoutAndInvalidate(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
