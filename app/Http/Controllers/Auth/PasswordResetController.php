<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showLinkRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email']]);

        // Always return the same generic confirmation to avoid account enumeration.
        Password::sendResetLink($request->only('email'));

        return back()->with('status', 'If an account matches that email address, a password reset link has been sent.');
    }

    public function showResetForm(Request $request): View
    {
        return view('auth.reset-password', [
            'token' => (string) $request->query('token', ''),
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $minLength = (int) config('bakas.auth.password_min_length', 12);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:'.$minLength, 'confirmed'],
        ]);

        $status = Password::reset(
            [
                'email' => $validated['email'],
                'token' => $validated['token'],
                'password' => $validated['password'],
                'password_confirmation' => (string) $request->input('password_confirmation'),
            ],
            function (User $user, string $password): void {
                // Procedure-backed persistence; TOTP / passkeys are preserved.
                DB::statement(
                    'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
                    [$user->user_id, Hash::make($password), $user->user_id, 1]
                );
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'The password reset link is invalid or has expired.']);
        }

        // Fresh login is required after a reset; no auto-login.
        return redirect()->route('login')->with('status', 'Password has been reset. Please sign in again.');
    }
}
