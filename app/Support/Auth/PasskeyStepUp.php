<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Action-bound, one-use passkey step-up marker.
 *
 * Stored only in the server-side session: an action begins a pending step-up
 * context (action + target id + user + nonce, short expiry); verification
 * options are bound to that exact pending context (nonce, action, target,
 * user, expiry) and consumed on one confirm attempt; a successful WebAuthn
 * assertion marks that context verified; the matching action consumes it once.
 */
class PasskeyStepUp
{
    private const SESSION_KEY = 'passkey.step_up';

    private const SESSION_VERIFICATION = 'passkey.verification';

    public const ACTION_ADMIN_MFA_RESET = 'admin.mfa_reset';

    public const ACTION_REGISTRAR_APPLY_CHANGE = 'registrar.apply_grade_change';

    public const ACTION_REGISTRAR_REVOKE_SLIP = 'registrar.revoke_slip';

    public function begin(Request $request, string $action, int|string $targetId): string
    {
        $nonce = Str::random(40);

        // A new pending action invalidates any options issued for a previous one.
        $request->session()->forget(self::SESSION_VERIFICATION);

        $request->session()->put(self::SESSION_KEY, [
            'action' => $action,
            'target_id' => (string) $targetId,
            'nonce' => $nonce,
            'user_id' => (int) $request->user()?->user_id,
            'expires_at' => time() + 300,
            'verified' => false,
        ]);

        return $nonce;
    }

    /**
     * Return the unexpired pending step-up context for the current user, or
     * null when missing, expired, or belonging to another user.
     *
     * @return array<string, mixed>|null
     */
    public function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            $request->session()->forget([self::SESSION_KEY, self::SESSION_VERIFICATION]);

            return null;
        }

        $userId = (int) $request->user()?->user_id;

        if ($userId <= 0 || (int) ($pending['user_id'] ?? 0) !== $userId) {
            return null;
        }

        return $pending;
    }

    public function hasPending(Request $request): bool
    {
        return $this->pending($request) !== null;
    }

    /**
     * Whether the pending step-up context is for exactly this action and target.
     */
    public function hasPendingFor(Request $request, string $action, int|string $targetId): bool
    {
        $pending = $this->pending($request);

        return $pending !== null
            && ($pending['action'] ?? null) === $action
            && (string) ($pending['target_id'] ?? '') === (string) $targetId;
    }

    /**
     * Bind the serialized WebAuthn request options to the currently pending
     * step-up context so a later confirm must match nonce/action/target/user.
     */
    public function storeVerificationOptions(Request $request, string $serializedOptions): bool
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return false;
        }

        $request->session()->put(self::SESSION_VERIFICATION, [
            'options' => $serializedOptions,
            'nonce' => (string) $pending['nonce'],
            'action' => (string) $pending['action'],
            'target_id' => (string) $pending['target_id'],
            'user_id' => (int) $pending['user_id'],
            'expires_at' => (int) $pending['expires_at'],
            'issued_at' => time(),
        ]);

        return true;
    }

    /**
     * Atomically pull the verification options and validate that they were
     * issued for the currently pending action/target/nonce/user and are not
     * expired. The record is always consumed (one confirmation attempt only).
     *
     * @return array{options: ?string, nonce: ?string, error: ?string}
     */
    public function pullVerificationOptions(Request $request): array
    {
        $record = $request->session()->pull(self::SESSION_VERIFICATION);

        if (! is_array($record)) {
            return ['options' => null, 'nonce' => null, 'error' => 'no_verification_context'];
        }

        $pending = $this->pending($request);

        if ($pending === null) {
            return ['options' => null, 'nonce' => null, 'error' => 'pending_missing_or_expired'];
        }

        if ((int) ($record['expires_at'] ?? 0) < time()) {
            return ['options' => null, 'nonce' => null, 'error' => 'expired'];
        }

        $userId = (int) $request->user()?->user_id;

        if ((int) ($record['user_id'] ?? 0) !== $userId || (int) ($pending['user_id'] ?? 0) !== $userId) {
            return ['options' => null, 'nonce' => null, 'error' => 'user_mismatch'];
        }

        if (! hash_equals((string) ($pending['nonce'] ?? ''), (string) ($record['nonce'] ?? ''))
            || (string) ($pending['action'] ?? '') !== (string) ($record['action'] ?? '')
            || (string) ($pending['target_id'] ?? '') !== (string) ($record['target_id'] ?? '')) {
            return ['options' => null, 'nonce' => null, 'error' => 'context_mismatch'];
        }

        $options = $record['options'] ?? null;

        if (! is_string($options) || $options === '') {
            return ['options' => null, 'nonce' => null, 'error' => 'no_verification_context'];
        }

        return ['options' => $options, 'nonce' => (string) $record['nonce'], 'error' => null];
    }

    public function markVerified(Request $request, ?string $expectedNonce = null): bool
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return false;
        }

        if ($expectedNonce !== null && ! hash_equals((string) $pending['nonce'], $expectedNonce)) {
            return false;
        }

        $pending['verified'] = true;
        $pending['verified_at'] = time();
        $request->session()->put(self::SESSION_KEY, $pending);

        return true;
    }

    public function isVerified(Request $request, string $action, int|string $targetId): bool
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return false;
        }

        return ($pending['verified'] ?? false) === true
            && ($pending['action'] ?? null) === $action
            && (string) ($pending['target_id'] ?? '') === (string) $targetId;
    }

    public function consume(Request $request, string $action, int|string $targetId): bool
    {
        if (! $this->isVerified($request, $action, $targetId)) {
            return false;
        }

        $request->session()->forget([self::SESSION_KEY, self::SESSION_VERIFICATION]);

        return true;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::SESSION_VERIFICATION]);
    }
}
