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
            'account_state' => $this->snapshot($user),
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
            $request->session()->forget(['auth.pending', 'auth.enrollment']);

            return null;
        }

        $snapshot = $pending['account_state'] ?? null;

        if (! is_array($snapshot) || $snapshot !== $this->snapshot($user)) {
            $request->session()->forget(['auth.pending', 'auth.enrollment']);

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

        $user = User::find($pending['user_id'] ?? null);

        if (! $user || ! $user->is_active) {
            $request->session()->forget(['auth.pending', 'auth.enrollment']);

            return;
        }

        $pending['stage'] = $stage;
        $pending['expires_at'] = time() + ((int) config('bakas.auth.pending_ttl_minutes', 10) * 60);
        $pending['account_state'] = $this->snapshot($user);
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
        $request->session()->put('auth.session_epoch', (int) $user->session_epoch);
        $request->session()->forget(['auth.pending', 'auth.enrollment']);

        DB::transaction(function () use ($user): void {
            DB::statement('EXEC dbo.usp_UpdateLastLogin @user_id = ?', [$user->user_id]);

            $this->audit->log($user->user_id, 'AUTH', 'LOGIN_SUCCESS', 'users', (string) $user->user_id);
        });
    }

    /**
     * Re-synchronise the current session's epoch after a self-service account
     * change that bumps the stored epoch (own password change / TOTP disable),
     * so the acting session stays valid while all other sessions are revoked.
     */
    public function syncEpoch(Request $request): void
    {
        $user = $request->user();

        if ($user === null) {
            return;
        }

        $current = User::find($user->user_id);

        if ($current !== null) {
            $request->session()->put('auth.session_epoch', (int) $current->session_epoch);
        }
    }

    /**
     * Stable account-state fingerprint used to bind pending authentication
     * and invalidate it when the account changes between factors.
     *
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        return [
            'session_epoch' => (int) $user->session_epoch,
            'is_active' => (bool) $user->is_active,
            'must_change_password' => (bool) $user->must_change_password,
            'role_code' => (string) $user->role_code,
            'email' => (string) $user->email,
            'student_number' => $user->student_number === null ? null : (string) $user->student_number,
            'department_id' => $user->department_id === null ? null : (int) $user->department_id,
            'two_factor_confirmed_at' => $user->getRawOriginal('two_factor_confirmed_at') === null
                ? null
                : (string) $user->getRawOriginal('two_factor_confirmed_at'),
        ];
    }
}
