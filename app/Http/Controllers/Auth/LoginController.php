<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\AuthSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Valid bcrypt(cost 12) hash of an unguessable throwaway string. Used so
     * unknown-email logins still perform one password verification (removing
     * the obvious timing difference). Never matches any real password.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$zPeF93EloLY.ecLRtAAKbeSrT4QbNbHhn1Lv2WJzpGlrJdespPUaK';

    public function __construct(
        private readonly AuthSession $authSession,
        private readonly AuditLogger $audit,
    ) {}

    public static function dummyPasswordHash(): string
    {
        return self::DUMMY_PASSWORD_HASH;
    }

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower($validated['email']);
        $throttleKey = 'login:'.$email.'|'.$request->ip();
        $accountKey = 'login-account:'.$email;
        $globalKey = 'login-global:'.$request->ip();
        $maxAttempts = (int) config('bakas.auth.max_login_attempts', 5);
        $accountMaxAttempts = (int) config('bakas.auth.account_max_login_attempts', 10);
        $globalMaxAttempts = (int) config('bakas.auth.global_max_login_attempts', 100);
        $decaySeconds = (int) config('bakas.auth.login_decay_minutes', 15) * 60;

        $throttleScope = null;
        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $throttleScope = 'email_ip';
        } elseif (RateLimiter::tooManyAttempts($accountKey, $accountMaxAttempts)) {
            $throttleScope = 'account';
        } elseif (RateLimiter::tooManyAttempts($globalKey, $globalMaxAttempts)) {
            $throttleScope = 'ip';
        }

        if ($throttleScope !== null) {
            $this->audit->log(null, 'AUTH', 'LOGIN_THROTTLED', 'users', null, 'FAILURE', ['scope' => $throttleScope]);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Too many login attempts. Please try again later.']);
        }

        $user = User::where('email', $validated['email'])->first();

        // Always run a password verification, even for unknown accounts, so
        // the response does not reveal whether the email exists via timing.
        $passwordHash = ($user !== null && (string) $user->password !== '')
            ? (string) $user->password
            : self::DUMMY_PASSWORD_HASH;
        $passwordMatches = Hash::check($validated['password'], $passwordHash);

        // Generic failure message: never reveal whether the email exists or
        // whether the account is inactive.
        if ($user === null || ! $passwordMatches || ! $user->is_active) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            RateLimiter::hit($accountKey, $decaySeconds);
            RateLimiter::hit($globalKey, $decaySeconds);
            $this->audit->log($user?->user_id, 'AUTH', 'LOGIN_FAILED', 'users', $user ? (string) $user->user_id : null, 'FAILURE');

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        RateLimiter::clear($globalKey);

        // Transparent P1-03 upgrade: a legacy bcrypt hash that just verified is
        // rehashed to the configured driver on successful login.
        if (Hash::needsRehash($passwordHash)) {
            DB::transaction(function () use ($user, $validated): void {
                DB::statement(
                    'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
                    [$user->user_id, Hash::make($validated['password']), $user->user_id, 0]
                );
            });

            $user->refresh();
        }

        if ($user->must_change_password) {
            $this->authSession->begin($request, $user, AuthSession::STAGE_FIRST_LOGIN_PASSWORD);

            return redirect()->route('security.first-login-password')
                ->with('status', 'Password verified. Choose a new password to continue.');
        }

        if ($user->role_code !== 'STUDENT' && $user->two_factor_confirmed_at === null) {
            $this->authSession->begin($request, $user, AuthSession::STAGE_FIRST_FACTOR_ENROLLMENT);

            return redirect()->route('security.first-factor-enrollment')
                ->with('status', 'Password verified. Set up two-factor authentication to continue.');
        }

        if ($user->two_factor_confirmed_at !== null) {
            $this->authSession->begin($request, $user, AuthSession::STAGE_TWO_FACTOR_CHALLENGE);

            return redirect()->route('two-factor-challenge')
                ->with('status', 'Password verified. Enter the code from your authenticator app.');
        }

        $this->authSession->complete($request, $user);

        return redirect()->intended(route('dashboard'))
            ->with('status', 'Signed in successfully.');
    }
}
