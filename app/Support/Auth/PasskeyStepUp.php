<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Action-bound, one-use passkey step-up marker.
 *
 * Stored only in the server-side session: an action begins a pending step-up
 * context (action + target id, short expiry); a successful WebAuthn assertion
 * marks that context verified; the matching action consumes it exactly once.
 */
class PasskeyStepUp
{
    private const SESSION_KEY = 'passkey.step_up';

    public const ACTION_ADMIN_MFA_RESET = 'admin.mfa_reset';

    public const ACTION_REGISTRAR_APPLY_CHANGE = 'registrar.apply_grade_change';

    public const ACTION_REGISTRAR_REVOKE_SLIP = 'registrar.revoke_slip';

    public function begin(Request $request, string $action, int|string $targetId): string
    {
        $nonce = Str::random(40);

        $request->session()->put(self::SESSION_KEY, [
            'action' => $action,
            'target_id' => (string) $targetId,
            'nonce' => $nonce,
            'expires_at' => time() + 300,
            'verified' => false,
        ]);

        return $nonce;
    }

    public function hasPending(Request $request): bool
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            $request->session()->forget(self::SESSION_KEY);

            return false;
        }

        return true;
    }

    public function markVerified(Request $request): bool
    {
        if (! $this->hasPending($request)) {
            return false;
        }

        $pending = $request->session()->get(self::SESSION_KEY);
        $pending['verified'] = true;
        $pending['verified_at'] = time();
        $request->session()->put(self::SESSION_KEY, $pending);

        return true;
    }

    public function isVerified(Request $request, string $action, int|string $targetId): bool
    {
        if (! $this->hasPending($request)) {
            return false;
        }

        $pending = $request->session()->get(self::SESSION_KEY);

        return ($pending['verified'] ?? false) === true
            && ($pending['action'] ?? null) === $action
            && ($pending['target_id'] ?? null) === (string) $targetId;
    }

    public function consume(Request $request, string $action, int|string $targetId): bool
    {
        if (! $this->isVerified($request, $action, $targetId)) {
            return false;
        }

        $request->session()->forget(self::SESSION_KEY);

        return true;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
