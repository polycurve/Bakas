<?php

namespace App\Support\Auth;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuthSession
{
    public function __construct(private readonly AuditLogger $audit) {}

    public const STAGE_FIRST_LOGIN_PASSWORD = 'first_login_password';

    public const STAGE_FIRST_FACTOR_ENROLLMENT = 'first_factor_enrollment';

    public const STAGE_RECOVERY_ACKNOWLEDGE = 'recovery_acknowledge';

    public const STAGE_TWO_FACTOR_CHALLENGE = 'two_factor_challenge';

    /**
     * Begin a pre-authentication state after a correct password. The user is
     * NOT authenticated until every required factor is complete.
     */
    public function begin(Request $request, User $user, string $stage): void
    {
        $request->session()->regenerate();

        $request->session()->put('auth.pending', [
            'user_id' => $user->user_id,
            'stage' => $stage,
            'expires_at' => time() + ((int) config('bakas.auth.pending_ttl_minutes', 10) * 60),
        ]);
    }

    public function stage(Request $request): ?string
    {
        $pending = $request->session()->get('auth.pending');

        if (! is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            $request->session()->forget('auth.pending');

            return null;
        }

        return (string) ($pending['stage'] ?? '');
    }

    /**
     * Resolve the pending user only when the pending state is unexpired, in
     * the expected stage, and the account is still active.
     */
    public function user(Request $request, string $expectedStage): ?User
    {
        $pending = $request->session()->get('auth.pending');

        if (! is_array($pending) || ($pending['stage'] ?? null) !== $expectedStage) {
            return null;
        }

        if ((int) ($pending['expires_at'] ?? 0) < time()) {
            $request->session()->forget('auth.pending');

            return null;
        }

        $user = User::find($pending['user_id'] ?? null);

        if (! $user || ! $user->is_active) {
            $request->session()->forget('auth.pending');

            return null;
        }

        return $user;
    }

    public function advance(Request $request, string $stage): void
    {
        $pending = $request->session()->get('auth.pending');

        if (! is_array($pending)) {
            return;
        }

        $pending['stage'] = $stage;
        $pending['expires_at'] = time() + ((int) config('bakas.auth.pending_ttl_minutes', 10) * 60);
        $request->session()->put('auth.pending', $pending);
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(['auth.pending', 'auth.enrollment']);
    }

    /**
     * Complete authentication after all required factors passed. Rotates the
     * session id, starts idle/absolute timers, and records last login.
     */
    public function complete(Request $request, User $user): void
    {
        Auth::login($user);
        $request->session()->regenerate();

        $now = time();
        $request->session()->put('auth.started_at', $now);
        $request->session()->put('auth.last_activity_at', $now);
        $request->session()->forget(['auth.pending', 'auth.enrollment']);

        DB::transaction(function () use ($user): void {
            DB::statement('EXEC dbo.usp_UpdateLastLogin @user_id = ?', [$user->user_id]);

            $this->audit->log($user->user_id, 'AUTH', 'LOGIN_SUCCESS', 'users', (string) $user->user_id);
        });
    }
}
