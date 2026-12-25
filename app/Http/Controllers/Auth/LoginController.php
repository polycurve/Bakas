<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\AuthSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly AuthSession $authSession,
        private readonly AuditLogger $audit,
    ) {}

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

        $throttleKey = 'login:'.strtolower($validated['email']).'|'.$request->ip();
        $maxAttempts = (int) config('bakas.auth.max_login_attempts', 5);
        $decaySeconds = (int) config('bakas.auth.login_decay_minutes', 15) * 60;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Too many login attempts. Please try again later.']);
        }

        $user = User::where('email', $validated['email'])->first();

        // Generic failure message: never reveal whether the email exists or
        // whether the account is inactive.
        if (! $user || ! Hash::check($validated['password'], $user->password) || ! $user->is_active) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $this->audit->log($user?->user_id, 'AUTH', 'LOGIN_FAILED', 'users', $user ? (string) $user->user_id : null, 'FAILURE');

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear($throttleKey);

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
