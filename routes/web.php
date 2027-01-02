<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Auth\FirstFactorEnrollmentController;
use App\Http\Controllers\Auth\FirstLoginPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Changes\AttendanceExemptionController;
use App\Http\Controllers\Changes\ChangeApplicationController;
use App\Http\Controllers\Changes\ChangeQueueController;
use App\Http\Controllers\Changes\EvidenceController;
use App\Http\Controllers\Changes\GradeChangeRequestController;
use App\Http\Controllers\ConcernController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadlineTrackerController;
use App\Http\Controllers\Instructor\AttendanceController;
use App\Http\Controllers\Instructor\GradebookController;
use App\Http\Controllers\LedgerAuditController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Profile\PasskeyController;
use App\Http\Controllers\ProfileSecurityController;
use App\Http\Controllers\Registrar\DepartmentController;
use App\Http\Controllers\Registrar\SectionController;
use App\Http\Controllers\Registrar\SlipController;
use App\Http\Controllers\Registrar\SubjectController;
use App\Http\Controllers\Registrar\TermController;
use App\Http\Controllers\SlipVerificationController;
use App\Http\Controllers\StudentPortalController;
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

    // Readiness probe: 503 (status "unavailable") when the database is down.
    // Framework liveness stays separate at /up.
    return response()->json([
        'status' => $database === 'ok' ? 'ok' : 'unavailable',
        'app' => config('app.name'),
        'database' => $database,
        'time_utc' => now('UTC')->toIso8601String(),
    ], $database === 'ok' ? 200 : 503);
})->name('health');

// Pre-authentication and public account-recovery flows.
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

    Route::get('/password/email', [PasswordResetController::class, 'showLinkRequestForm'])
        ->name('password.request');
    Route::post('/password/email', [PasswordResetController::class, 'sendResetLinkEmail'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/password/reset', [PasswordResetController::class, 'showResetForm'])
        ->name('password.reset');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])
        ->name('password.update');
});

// Public grade-slip verification: opaque token, rate-limited, minimal disclosure.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/slips/verify/{token}', [SlipVerificationController::class, 'show'])->name('slips.verify.show');
    Route::post('/slips/verify/{token}/compare', [SlipVerificationController::class, 'compare'])->name('slips.verify.compare');
});

Route::middleware(['auth', 'session.policy'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Notification center (derived from audit/ledger events; all roles).
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');

    // Own account security settings.
    Route::get('/profile/security', [ProfileSecurityController::class, 'show'])
        ->name('profile.security');
    Route::patch('/profile/security/password', [ProfileSecurityController::class, 'updatePassword'])
        ->name('profile.security.password.update');
    Route::post('/profile/security/recovery-codes/rotate', [ProfileSecurityController::class, 'rotateRecoveryCodes'])
        ->name('profile.security.recovery-codes.rotate');
    Route::post('/profile/security/totp/enrollment', [ProfileSecurityController::class, 'enrollTotp'])
        ->name('profile.security.totp.enrollment');
    Route::post('/profile/security/totp/confirm', [ProfileSecurityController::class, 'confirmTotp'])
        ->name('profile.security.totp.confirm');
    Route::delete('/profile/security/totp', [ProfileSecurityController::class, 'disableTotp'])
        ->name('profile.security.totp.destroy');

    // Registrar/Administrator passkey enrollment and action-bound step-up.
    Route::get('/profile/security/passkeys', [PasskeyController::class, 'index'])
        ->name('profile.security.passkeys.index');
    Route::post('/profile/security/passkeys/options', [PasskeyController::class, 'options'])
        ->name('profile.security.passkeys.options');
    Route::post('/profile/security/passkeys/confirm/options', [PasskeyController::class, 'confirmOptions'])
        ->name('profile.security.passkeys.confirm-options');
    Route::post('/profile/security/passkeys/confirm', [PasskeyController::class, 'confirm'])
        ->name('profile.security.passkeys.confirm');
    Route::post('/profile/security/passkeys', [PasskeyController::class, 'store'])
        ->name('profile.security.passkeys.store');
    Route::delete('/profile/security/passkeys/{passkey}', [PasskeyController::class, 'destroy'])
        ->whereNumber('passkey')
        ->name('profile.security.passkeys.destroy');

    // Administrator account management (metadata only; no grade data).
    Route::get('/admin/users', [AdminUserController::class, 'index'])
        ->name('admin.users.index');
    Route::get('/admin/users/create', [AdminUserController::class, 'create'])
        ->name('admin.users.create');
    Route::post('/admin/users', [AdminUserController::class, 'store'])
        ->name('admin.users.store');
    Route::get('/admin/users/{user}', [AdminUserController::class, 'show'])
        ->whereNumber('user')
        ->name('admin.users.show');
    Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])
        ->whereNumber('user')
        ->name('admin.users.update');
    Route::post('/admin/users/{user}/mfa-reset', [AdminUserController::class, 'resetMfa'])
        ->whereNumber('user')
        ->name('admin.users.mfa-reset');

    // Registrar academic structure and enrollment (blueprint Stage 4 / route registry).
    Route::middleware('role:REGISTRAR')->prefix('registrar')->name('registrar.')->group(function () {
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::patch('/departments/{department}', [DepartmentController::class, 'update'])
            ->whereNumber('department')->name('departments.update');

        Route::get('/terms', [TermController::class, 'index'])->name('terms.index');
        Route::post('/terms', [TermController::class, 'store'])->name('terms.store');
        Route::patch('/terms/{term}', [TermController::class, 'update'])
            ->whereNumber('term')->name('terms.update');

        Route::get('/subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::post('/subjects', [SubjectController::class, 'store'])->name('subjects.store');
        Route::patch('/subjects/{subject}', [SubjectController::class, 'update'])
            ->whereNumber('subject')->name('subjects.update');

        Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
        Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
        Route::patch('/sections/{section}', [SectionController::class, 'update'])
            ->whereNumber('section')->name('sections.update');

        Route::get('/sections/{section}/enrollments', [SectionController::class, 'enrollments'])
            ->whereNumber('section')->name('sections.enrollments');
        Route::post('/sections/{section}/enrollments', [SectionController::class, 'storeEnrollment'])
            ->whereNumber('section')->name('sections.enrollments.store');
        Route::patch('/sections/{section}/enrollments/{enrollment}', [SectionController::class, 'updateEnrollment'])
            ->whereNumber('section')->whereNumber('enrollment')->name('sections.enrollments.update');

        Route::get('/deadlines', [DeadlineTrackerController::class, 'registrar'])
            ->name('deadlines.index');
        Route::put('/sections/{section}/attendance/hours', [AttendanceController::class, 'updateTotalHours'])
            ->whereNumber('section')->name('sections.attendance.hours');
    });

    // Instructor gradebook, formula versions and draft grade entries (Stage 5).
    Route::middleware('role:INSTRUCTOR')->prefix('instructor')->name('instructor.')->group(function () {
        Route::get('/sections', [GradebookController::class, 'sections'])->name('sections.index');
        Route::get('/sections/{section}/gradebook', [GradebookController::class, 'gradebook'])
            ->whereNumber('section')->name('sections.gradebook');
        Route::get('/sections/{section}/attendance', [AttendanceController::class, 'index'])
            ->whereNumber('section')->name('sections.attendance.index');
        Route::put('/sections/{section}/attendance/hours', [AttendanceController::class, 'updateTotalHours'])
            ->whereNumber('section')->name('sections.attendance.hours');
        Route::put('/sections/{section}/enrollments/{enrollment}/attendance', [AttendanceController::class, 'updateSummary'])
            ->whereNumber('section')->whereNumber('enrollment')->name('sections.attendance.update');
        Route::post('/sections/{section}/enrollments/{enrollment}/attendance/exemption', [AttendanceController::class, 'requestExemption'])
            ->whereNumber('section')->whereNumber('enrollment')->name('sections.attendance.request-exemption');
        Route::get('/sections/{section}/formulas', [GradebookController::class, 'formulas'])
            ->whereNumber('section')->name('sections.formulas.index');
        Route::post('/sections/{section}/formulas', [GradebookController::class, 'storeFormula'])
            ->whereNumber('section')->name('sections.formulas.store');
        Route::patch('/formula-versions/{version}', [GradebookController::class, 'updateFormula'])
            ->whereNumber('version')->name('formula-versions.update');
        Route::post('/sections/{section}/submit', [GradebookController::class, 'submit'])
            ->whereNumber('section')->name('sections.submit');
        Route::get('/sections/{section}/submit', [GradebookController::class, 'submitReview'])
            ->whereNumber('section')->name('sections.submit.review');
        Route::put('/grade-entries/{entry}', [GradebookController::class, 'updateGradeEntry'])
            ->whereNumber('entry')->name('grade-entries.update');
        Route::put('/sections/{section}/enrollments/{enrollment}/grade-draft', [GradebookController::class, 'storeGradeDraft'])
            ->whereNumber('section')->whereNumber('enrollment')->name('grade-drafts.store');
        Route::put('/sections/{section}/drafts/batch', [GradebookController::class, 'batchSaveDrafts'])
            ->whereNumber('section')->name('grade-drafts.batch');
        Route::get('/deadlines', [DeadlineTrackerController::class, 'instructor'])
            ->name('deadlines.index');
    });

    // Grade correction request creation (original Course Instructor).
    Route::middleware('role:INSTRUCTOR')->group(function () {
        Route::post('/instructor/grade-entries/{entry}/change-requests', [GradeChangeRequestController::class, 'store'])
            ->whereNumber('entry')->name('instructor.change-requests.store');
    });

    // Academic approval workflow (Stage 7).
    Route::middleware('role:PROGRAM_HEAD')->group(function () {
        Route::get('/changes/queues/program-head', [ChangeQueueController::class, 'programHead'])
            ->name('changes.queues.program-head');
        Route::post('/changes/{changeRequest}/program-head-decision', [ChangeQueueController::class, 'programHeadDecision'])
            ->whereNumber('changeRequest')->name('changes.program-head-decision');
    });

    Route::middleware('role:COLLEGE_DEAN')->group(function () {
        Route::get('/changes/queues/college-dean', [ChangeQueueController::class, 'collegeDean'])
            ->name('changes.queues.college-dean');
        Route::post('/changes/{changeRequest}/college-dean-decision', [ChangeQueueController::class, 'collegeDeanDecision'])
            ->whereNumber('changeRequest')->name('changes.college-dean-decision');
        Route::get('/changes/queues/attendance-exemptions', [AttendanceExemptionController::class, 'queue'])
            ->name('changes.queues.attendance-exemptions');
        Route::post('/changes/attendance-exemptions/{enrollment}/decision', [AttendanceExemptionController::class, 'decide'])
            ->whereNumber('enrollment')->name('changes.attendance-exemptions.decision');
    });

    Route::middleware('role:VPAA')->group(function () {
        Route::get('/changes/queues/vpaa', [ChangeQueueController::class, 'vpaa'])
            ->name('changes.queues.vpaa');
        Route::post('/changes/{changeRequest}/vpaa-decision', [ChangeQueueController::class, 'vpaaDecision'])
            ->whereNumber('changeRequest')->name('changes.vpaa-decision');
    });

    Route::get('/changes/{changeRequest}', [ChangeQueueController::class, 'show'])
        ->whereNumber('changeRequest')->name('changes.show');
    Route::get('/changes/{changeRequest}/evidence', [EvidenceController::class, 'download'])
        ->whereNumber('changeRequest')->name('changes.evidence.download');

    Route::middleware('role:REGISTRAR')->group(function () {
        Route::get('/registrar/changes/approved-for-application', [ChangeApplicationController::class, 'approved'])
            ->name('registrar.changes.approved');
        Route::post('/changes/{changeRequest}/apply', [ChangeApplicationController::class, 'apply'])
            ->whereNumber('changeRequest')->name('changes.apply');
        Route::post('/changes/{changeRequest}/evidence/scan', [EvidenceController::class, 'scan'])
            ->whereNumber('changeRequest')->name('changes.evidence.scan');
        Route::post('/changes/{changeRequest}/evidence/override', [EvidenceController::class, 'override'])
            ->whereNumber('changeRequest')->name('changes.evidence.override');
    });

    // Student portal (own records only; ownership enforced server-side).
    Route::middleware('role:STUDENT')->prefix('student')->name('student.')->group(function () {
        Route::get('/grades', [StudentPortalController::class, 'grades'])->name('grades.index');
        Route::get('/grades/{entry}/history', [StudentPortalController::class, 'history'])
            ->whereNumber('entry')->name('grades.history');
        Route::get('/concerns', [StudentPortalController::class, 'concerns'])->name('concerns.index');
        Route::post('/enrollments/{enrollment}/concerns', [StudentPortalController::class, 'storeConcern'])
            ->whereNumber('enrollment')->name('concerns.store');
        Route::get('/slips', [StudentPortalController::class, 'slips'])->name('slips.index');
        Route::get('/slips/{slip}/pdf', [StudentPortalController::class, 'slipPdf'])
            ->whereNumber('slip')->name('slips.pdf');
        Route::get('/deadlines', [DeadlineTrackerController::class, 'student'])
            ->name('deadlines.index');
    });

    // Staff concern ticket list (authorized staff roles only, scoped server-side).
    Route::middleware('role:REGISTRAR,INSTRUCTOR,PROGRAM_HEAD,COLLEGE_DEAN')->group(function () {
        Route::get('/concerns', [ConcernController::class, 'index'])->name('concerns.index');
    });

    // Concern ticket detail and staff response (owner or authorized staff).
    Route::get('/concerns/{ticket}', [ConcernController::class, 'show'])
        ->whereNumber('ticket')->name('concerns.show');
    Route::patch('/concerns/{ticket}', [ConcernController::class, 'update'])
        ->whereNumber('ticket')->name('concerns.update');

    // Registrar grade slips: list, issue, revoke, PDF.
    Route::middleware('role:REGISTRAR')->group(function () {
        Route::get('/registrar/slips', [SlipController::class, 'index'])->name('registrar.slips.index');
        Route::post('/registrar/slips', [SlipController::class, 'store'])->name('registrar.slips.store');
        Route::post('/registrar/students/{student}/terms/{term}/slips', [SlipController::class, 'issue'])
            ->whereNumber('student')->whereNumber('term')->name('registrar.slips.issue');
        Route::post('/registrar/slips/{slip}/revoke', [SlipController::class, 'revoke'])
            ->whereNumber('slip')->name('registrar.slips.revoke');
        Route::get('/registrar/slips/{slip}/pdf', [SlipController::class, 'pdf'])
            ->whereNumber('slip')->name('registrar.slips.pdf');
        Route::get('/registrar/ledger/verify', [LedgerAuditController::class, 'verify'])
            ->name('registrar.ledger.verify');
    });

    // Auditor read-only, redacted views (Stage 9).
    Route::middleware('role:AUDITOR')->group(function () {
        Route::get('/auditor/ledger/verify', [LedgerAuditController::class, 'verify'])
            ->name('auditor.ledger.verify');
        Route::get('/auditor/security-events', [LedgerAuditController::class, 'securityEvents'])
            ->name('auditor.security-events');
    });
});
