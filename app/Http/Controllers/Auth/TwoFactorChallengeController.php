<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\AuthSession;
use App\Support\Auth\RecoveryCodeMatcher;
use App\Support\Auth\SqlRowVersion;
use App\Support\Auth\TotpService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly AuthSession $authSession,
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->authSession->user($request, AuthSession::STAGE_TWO_FACTOR_CHALLENGE)) {
            return redirect()->route('login')
                ->with('status', 'Your verification session expired. Sign in again to continue.');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authSession->user($request, AuthSession::STAGE_TWO_FACTOR_CHALLENGE);

        if (! $user) {
            return redirect()->route('login')
                ->with('status', 'Your verification session expired. Sign in again to continue.');
        }

        $throttleKey = 'two-factor:'.$user->user_id.'|'.$request->ip();
        $maxAttempts = (int) config('bakas.auth.max_login_attempts', 5);
        $decaySeconds = (int) config('bakas.auth.login_decay_minutes', 15) * 60;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'throttled']);

            return back()->withErrors(['code' => 'Too many attempts. Please try again later.']);
        }

        if ($request->has('code') && $request->input('code') !== null) {
            $request->merge([
                'code' => TotpService::normalizeCode(is_string($request->input('code')) ? $request->input('code') : ''),
            ]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'digits:6'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $code = $validated['code'] ?? null;
        $recoveryCode = $validated['recovery_code'] ?? null;

        if (! filled($code) && ! filled($recoveryCode)) {
            return back()->withErrors(['code' => 'Enter an authentication code or a recovery code.']);
        }

        if (filled($code)) {
            return $this->verifyTotp($request, $user, (string) $code, $throttleKey, $decaySeconds);
        }

        return $this->verifyRecoveryCode($request, $user, trim((string) $recoveryCode), $throttleKey, $decaySeconds);
    }

    private function verifyTotp(Request $request, $user, string $code, string $throttleKey, int $decaySeconds): RedirectResponse
    {
        $encryptedSecret = $user->getRawOriginal('two_factor_secret');

        if (! is_string($encryptedSecret) || $encryptedSecret === '') {
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'not_configured']);

            return back()->withErrors(['code' => 'Two-factor authentication is not set up on this account.']);
        }

        $secret = Crypt::decryptString($encryptedSecret);
        $step = $this->totp->verifyAndGetStep($secret, $code);

        if ($step === null) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'invalid_code']);

            return back()->withErrors(['code' => 'The authentication code is invalid.']);
        }

        try {
            // Atomic replay protection: the step can only be consumed once.
            DB::transaction(function () use ($user, $step): void {
                DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$user->user_id, $step]);
            });
        } catch (QueryException) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'replay']);

            return back()->withErrors(['code' => 'This authentication code has already been used. Wait for the next code.']);
        }

        RateLimiter::clear($throttleKey);
        $this->authSession->complete($request, $user);

        return redirect()->intended(route('dashboard'));
    }

    private function verifyRecoveryCode(Request $request, $user, string $recoveryCode, string $throttleKey, int $decaySeconds): RedirectResponse
    {
        $encryptedCodes = $user->getRawOriginal('two_factor_recovery_codes');
        $codes = [];

        if (is_string($encryptedCodes) && $encryptedCodes !== '') {
            $decoded = json_decode(Crypt::decryptString($encryptedCodes), true);
            $codes = is_array($decoded) ? array_values($decoded) : [];
        }

        $index = RecoveryCodeMatcher::matchIndex($codes, $recoveryCode);

        if ($index === null) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'invalid_recovery_code']);

            return back()->withErrors(['recovery_code' => 'The recovery code is invalid or has already been used.']);
        }

        // Single-use replacement with rowversion compare-and-set.
        unset($codes[$index]);
        $remaining = array_values($codes);
        $rowVersion = SqlRowVersion::hexForUser($user->user_id);

        try {
            DB::transaction(function () use ($rowVersion, $user, $remaining): void {
                DB::statement(
                    'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
                     EXEC dbo.usp_ReplaceRecoveryCodes @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv',
                    [$rowVersion, $user->user_id, $user->user_id, Crypt::encryptString((string) json_encode($remaining))]
                );
            });
        } catch (QueryException) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $this->audit->log($user->user_id, 'AUTH', 'TWO_FACTOR_FAILED', 'users', (string) $user->user_id, 'FAILURE', ['reason' => 'recovery_conflict']);

            return back()->withErrors(['recovery_code' => 'Recovery codes were changed concurrently. Please try again.']);
        }

        RateLimiter::clear($throttleKey);
        $this->audit->log($user->user_id, 'AUTH', 'RECOVERY_CODE_USED', 'users', (string) $user->user_id);
        $this->authSession->complete($request, $user);

        return redirect()->intended(route('dashboard'));
    }
}
