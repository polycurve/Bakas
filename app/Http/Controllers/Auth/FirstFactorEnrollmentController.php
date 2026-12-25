<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\AuthSession;
use App\Support\Auth\SqlRowVersion;
use App\Support\Auth\TotpService;
use App\Support\Qr\QrPng;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FirstFactorEnrollmentController extends Controller
{
    public function __construct(
        private readonly AuthSession $authSession,
        private readonly TotpService $totp,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->authSession->user($request, AuthSession::STAGE_FIRST_FACTOR_ENROLLMENT);

        if (! $user) {
            $user = $this->authSession->user($request, AuthSession::STAGE_RECOVERY_ACKNOWLEDGE);

            if (! $user) {
                return redirect()->route('login')
                    ->with('status', 'Your security setup session expired. Sign in again to continue.');
            }

            return view('auth.first-factor-enrollment-acknowledge', [
                'codes' => $request->session()->get('auth.enrollment.recovery_codes', []),
            ]);
        }

        $secret = $request->session()->get('auth.enrollment.secret');

        if (! is_string($secret) || $secret === '') {
            $secret = $this->totp->generateSecret();
            $request->session()->put('auth.enrollment.secret', $secret);
        }

        $otpauthUri = $this->totp->provisioningUri($secret, (string) $user->email);

        return view('auth.first-factor-enrollment', [
            'secret' => $secret,
            'otpauthUri' => $otpauthUri,
            'qrDataUri' => QrPng::dataUri($otpauthUri, 6, 4),
            'accountLabel' => config('app.name', 'BAKAS').':'.$user->email,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $this->authSession->user($request, AuthSession::STAGE_FIRST_FACTOR_ENROLLMENT);

        if (! $user) {
            return redirect()->route('login')
                ->with('status', 'Your security setup session expired. Sign in again to continue.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $secret = $request->session()->get('auth.enrollment.secret');

        if (! is_string($secret) || $secret === '') {
            return redirect()->route('security.first-factor-enrollment')
                ->withErrors(['code' => 'Enrollment session expired. Please try again.']);
        }

        $step = $this->totp->verifyAndGetStep($secret, $validated['code']);

        if ($step === null) {
            return back()->withErrors(['code' => 'The authentication code is invalid.']);
        }

        DB::statement(
            'EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?',
            [$user->user_id, $user->user_id, Crypt::encryptString($secret)]
        );

        DB::statement(
            'EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?',
            [$user->user_id, $step]
        );

        $codes = [];
        $count = (int) config('bakas.auth.recovery_code_count', 8);

        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(Str::random(5).'-'.Str::random(5));
        }

        $encryptedCodes = Crypt::encryptString((string) json_encode($codes));
        $rowVersion = SqlRowVersion::hexForUser($user->user_id);

        DB::statement(
            'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
             EXEC dbo.usp_ConfirmUserTwoFactor @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv',
            [$rowVersion, $user->user_id, $user->user_id, $encryptedCodes]
        );

        $request->session()->put('auth.enrollment.recovery_codes', $codes);
        $this->authSession->advance($request, AuthSession::STAGE_RECOVERY_ACKNOWLEDGE);

        return redirect()->route('security.first-factor-enrollment');
    }

    public function acknowledge(Request $request): RedirectResponse
    {
        $user = $this->authSession->user($request, AuthSession::STAGE_RECOVERY_ACKNOWLEDGE);

        if (! $user) {
            return redirect()->route('login')
                ->with('status', 'Your security setup session expired. Sign in again to continue.');
        }

        $this->authSession->complete($request, $user);

        return redirect()->route('dashboard')
            ->with('status', 'Two-factor authentication is active. Welcome to BAKAS.');
    }
}
