<?php

namespace App\Http\Controllers;

use App\Rules\CommonPassword;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\AuthSession;
use App\Support\Auth\SqlRowVersion;
use App\Support\Auth\TotpService;
use App\Support\Qr\QrPng;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileSecurityController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TotpService $totp,
        private readonly AuthSession $authSession,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        $passkeys = in_array($user->role_code, ['REGISTRAR', 'ADMINISTRATOR'], true)
            ? DB::table('passkeys')
                ->where('user_id', $user->user_id)
                ->orderBy('created_at')
                ->get(['id', 'name', 'created_at', 'last_used_at'])
            : collect();

        return view('profile.security', [
            'user' => $user,
            'passkeys' => $passkeys,
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        $minLength = (int) config('bakas.auth.password_min_length', 12);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:'.$minLength, new CommonPassword, 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        if (Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['password' => 'The new password must be different from the current password.']);
        }

        DB::transaction(function () use ($user, $validated): void {
            DB::statement(
                'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
                [$user->user_id, Hash::make($validated['password']), $user->user_id, 1]
            );
        });

        // The password update bumps the account epoch and revokes other sessions;
        // keep the session that performed the change valid.
        $this->authSession->syncEpoch($request);

        $this->audit->log($user->user_id, 'AUTH', 'PASSWORD_CHANGED', 'users', (string) $user->user_id);

        return redirect()->route('profile.security')->with('status', 'Password changed.');
    }

    public function rotateRecoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate(['current_password' => ['required', 'string']]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        if ($user->two_factor_confirmed_at === null) {
            return back()->withErrors(['recovery_codes' => 'Enable two-factor authentication before rotating recovery codes.']);
        }

        $codes = $this->generateRecoveryCodes();
        $rowVersion = SqlRowVersion::hexForUser($user->user_id);

        try {
            DB::transaction(function () use ($user, $rowVersion, $codes): void {
                DB::statement(
                    'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
                     EXEC dbo.usp_ReplaceRecoveryCodes @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv',
                    [$rowVersion, $user->user_id, $user->user_id, Crypt::encryptString((string) json_encode($codes))]
                );
            });
        } catch (QueryException) {
            return back()->withErrors(['recovery_codes' => 'Recovery codes changed concurrently. Please try again.']);
        }

        $this->audit->log($user->user_id, 'SECURITY', 'RECOVERY_CODES_ROTATED', 'users', (string) $user->user_id);

        return redirect()->route('profile.security')
            ->with('status', 'Recovery codes rotated. Save the new codes now; they are shown once.')
            ->with('recovery_codes', $codes);
    }

    public function enrollTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role_code !== 'STUDENT') {
            return back()->withErrors(['totp' => 'Staff accounts must keep TOTP enabled through first-factor enrollment.']);
        }

        if ($user->two_factor_confirmed_at !== null) {
            return back()->withErrors(['totp' => 'TOTP is already enabled on this account.']);
        }

        $secret = $this->totp->generateSecret();
        $uri = $this->totp->provisioningUri($secret, (string) $user->email);

        $request->session()->put('totp_enrollment_secret', $secret);
        $request->session()->put('totp_enrollment_uri', $uri);
        $request->session()->put('totp_enrollment_qr', QrPng::dataUri($uri, 6, 4));

        return redirect()->route('profile.security');
    }

    public function confirmTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role_code !== 'STUDENT') {
            return back()->withErrors(['totp' => 'Staff accounts must keep TOTP enabled through first-factor enrollment.']);
        }

        $throttleKey = 'enrollment-confirm:'.$user->user_id.'|'.$request->ip();
        $maxAttempts = (int) config('bakas.auth.enrollment_confirm_attempts', 5);
        $decaySeconds = (int) config('bakas.auth.enrollment_confirm_decay_minutes', 15) * 60;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            return back()->withErrors(['code' => 'Too many attempts. Please try again later.']);
        }

        $request->merge([
            'code' => TotpService::normalizeCode(is_string($request->input('code')) ? $request->input('code') : ''),
        ]);

        $validated = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $secret = $request->session()->get('totp_enrollment_secret');

        if (! is_string($secret) || $secret === '') {
            return back()->withErrors(['code' => 'The enrollment session expired. Start TOTP enrollment again.']);
        }

        $step = $this->totp->verifyAndGetStep($secret, $validated['code']);

        if ($step === null) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            return back()->withErrors(['code' => 'The authentication code is invalid.']);
        }

        $codes = $this->generateRecoveryCodes();
        $encryptedCodes = Crypt::encryptString((string) json_encode($codes));

        try {
            // One transaction: secret store, step consume, and confirmation either
            // all commit or all roll back (no stranded half-enrolled account).
            DB::transaction(function () use ($user, $secret, $step, $encryptedCodes): void {
                DB::statement(
                    'EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?',
                    [$user->user_id, $user->user_id, Crypt::encryptString($secret)]
                );
                DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$user->user_id, $step]);

                $rowVersion = SqlRowVersion::hexForUser($user->user_id);

                DB::statement(
                    'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
                     EXEC dbo.usp_ConfirmUserTwoFactor @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv',
                    [$rowVersion, $user->user_id, $user->user_id, $encryptedCodes]
                );
            });
        } catch (QueryException) {
            return back()->withErrors(['code' => 'The authentication code could not be confirmed. Wait for the next code and try again.']);
        }

        RateLimiter::clear($throttleKey);
        $this->audit->log($user->user_id, 'SECURITY', 'TOTP_ENROLLED', 'users', (string) $user->user_id, 'SUCCESS', ['via' => 'profile']);
        $request->session()->forget(['totp_enrollment_secret', 'totp_enrollment_uri', 'totp_enrollment_qr']);

        return redirect()->route('profile.security')
            ->with('status', 'TOTP enabled. Save your recovery codes; they are shown once.')
            ->with('recovery_codes', $codes);
    }

    public function disableTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role_code !== 'STUDENT') {
            return back()->withErrors(['totp' => 'Staff accounts cannot disable TOTP.']);
        }

        $validated = $request->validate(['current_password' => ['required', 'string']]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        DB::transaction(function () use ($user): void {
            DB::statement(
                'EXEC dbo.usp_DisableUserTwoFactor @actor_user_id = ?, @user_id = ?',
                [$user->user_id, $user->user_id]
            );
        });

        // Disabling TOTP bumps the account epoch and revokes other sessions;
        // keep the session that performed the change valid.
        $this->authSession->syncEpoch($request);

        $request->session()->forget(['totp_enrollment_secret', 'totp_enrollment_uri', 'totp_enrollment_qr']);
        $this->audit->log($user->user_id, 'SECURITY', 'TOTP_DISABLED', 'users', (string) $user->user_id, 'SUCCESS', ['via' => 'profile']);

        return redirect()->route('profile.security')->with('status', 'TOTP disabled.');
    }

    /**
     * @return array<int, string>
     */
    private function generateRecoveryCodes(): array
    {
        $count = (int) config('bakas.auth.recovery_code_count', 8);
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(Str::random(5).'-'.Str::random(5));
        }

        return $codes;
    }
}
