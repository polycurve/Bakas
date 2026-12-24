<?php

use App\Http\Controllers\Auth\FirstFactorEnrollmentController;
use App\Http\Controllers\Auth\FirstLoginPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/health', function () {
    $database = 'ok';

    try {
        DB::connection()->getPdo();
    } catch (Throwable) {
        $database = 'unavailable';
    }

    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'database' => $database,
        'time_utc' => now('UTC')->toIso8601String(),
    ]);
})->name('health');

// Pre-authentication flows: a correct password only opens a short-lived
// pending state; none of these routes create an authenticated guard session.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/security/first-login-password', [FirstLoginPasswordController::class, 'edit'])
        ->name('security.first-login-password');
    Route::post('/security/first-login-password', [FirstLoginPasswordController::class, 'update'])
        ->name('security.first-login-password.update');

    Route::get('/security/first-factor-enrollment', [FirstFactorEnrollmentController::class, 'show'])
        ->name('security.first-factor-enrollment');
    Route::post('/security/first-factor-enrollment/confirm', [FirstFactorEnrollmentController::class, 'confirm'])
        ->name('security.first-factor-enrollment.confirm');
    Route::post('/security/first-factor-enrollment/acknowledge', [FirstFactorEnrollmentController::class, 'acknowledge'])
        ->name('security.first-factor-enrollment.acknowledge');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor-challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->name('two-factor-challenge.store');
});

Route::middleware(['auth', 'session.policy'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
