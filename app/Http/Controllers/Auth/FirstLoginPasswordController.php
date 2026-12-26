<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\CommonPassword;
use App\Support\Auth\AuthSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class FirstLoginPasswordController extends Controller
{
    public function __construct(private readonly AuthSession $authSession) {}

    public function edit(Request $request): View|RedirectResponse
    {
        if (! $this->authSession->user($request, AuthSession::STAGE_FIRST_LOGIN_PASSWORD)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Your session expired. Please sign in again.',
            ]);
        }

        return view('auth.first-login-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->authSession->user($request, AuthSession::STAGE_FIRST_LOGIN_PASSWORD);

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'Your session expired. Please sign in again.',
            ]);
        }

        $minLength = (int) config('bakas.auth.password_min_length', 12);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:'.$minLength, new CommonPassword, 'confirmed'],
        ]);

        if (Hash::check($validated['password'], $user->password)) {
            return back()->withErrors([
                'password' => 'The new password must be different from the temporary password.',
            ]);
        }

        DB::transaction(function () use ($user, $validated): void {
            DB::statement(
                'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
                [$user->user_id, Hash::make($validated['password']), $user->user_id, 1]
            );
        });

        $this->authSession->clear($request);

        // Fresh login is required after changing a temporary password.
        return redirect()->route('login')->with('status', 'Password changed. Please sign in again.');
    }
}
