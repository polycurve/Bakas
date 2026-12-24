<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionPolicy
{
    /**
     * Re-check account state on every request and enforce the 30-minute idle
     * timeout plus the non-sliding absolute session lifetime (8h staff / 12h
     * student), logging the user out when exceeded.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        $session = $request->session();

        if (! $user->is_active) {
            $this->logoutAndInvalidate($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Your session is no longer valid. Please sign in again.',
            ]);
        }

        $now = time();
        $startedAt = (int) $session->get('auth.started_at', $now);
        $lastActivity = (int) $session->get('auth.last_activity_at', $now);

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
