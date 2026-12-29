<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Auth\TotpService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdminUserController extends Controller
{
    /**
     * Roles that may be assigned when updating an existing account. Keeping
     * ADMINISTRATOR here only lets an existing bootstrap administrator retain
     * their role; promotion to ADMINISTRATOR is rejected separately.
     */
    private const ROLE_ALLOWLIST = [
        'INSTRUCTOR',
        'PROGRAM_HEAD',
        'COLLEGE_DEAN',
        'VPAA',
        'REGISTRAR',
        'STUDENT',
        'ADMINISTRATOR',
        'AUDITOR',
    ];

    /**
     * Roles that may be created through the UI. ADMINISTRATOR is deliberately
     * excluded: administrator accounts are bootstrap-only (provisioned directly
     * by a trusted operator out-of-band; see SETUP_GUIDE).
     */
    private const CREATE_ROLE_ALLOWLIST = [
        'INSTRUCTOR',
        'PROGRAM_HEAD',
        'COLLEGE_DEAN',
        'VPAA',
        'REGISTRAR',
        'STUDENT',
        'AUDITOR',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PasskeyStepUp $stepUp,
        private readonly TotpService $totp,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeAdministrator($request);

        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->select([
                'user_id',
                'display_name',
                'email',
                'role_code',
                'is_active',
                'must_change_password',
                'student_number',
                'last_login_at_utc',
                'two_factor_confirmed_at',
            ])
            ->when($q !== '', function ($query) use ($q): void {
                $pattern = $this->likePattern($q);

                $query->where(function ($where) use ($pattern): void {
                    $where->whereRaw("email LIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("display_name LIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("student_number LIKE ? ESCAPE '\\'", [$pattern]);
                });
            })
            ->orderBy('display_name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAdministrator($request);

        return view('admin.users.create');
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $this->authorizeAdministrator($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'display_name' => ['required', 'string', 'max:160'],
            'role_code' => ['required', 'string', Rule::in(self::CREATE_ROLE_ALLOWLIST)],
            'student_number' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $temporaryPassword = Str::password(20);

        try {
            $rows = DB::transaction(function () use ($request, $validated, $temporaryPassword) {
                return DB::select(
                    'DECLARE @uid BIGINT, @pk UNIQUEIDENTIFIER;
                     EXEC dbo.usp_ProvisionUser
                        @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?,
                        @student_number = ?, @reason = ?,
                        @user_id = @uid OUTPUT, @new_person_key = @pk OUTPUT;
                     SELECT @uid AS user_id;',
                    [
                        $request->user()->user_id,
                        $validated['email'],
                        $validated['display_name'],
                        $validated['role_code'],
                        Hash::make($temporaryPassword),
                        $validated['student_number'] ?? null,
                        $validated['reason'] ?? null,
                    ]
                );
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors([
                'email' => 'The account could not be created. The email may already be registered or the role is not allowed.',
            ]);
        }

        $userId = (int) $rows[0]->user_id;

        $this->audit->log(
            $request->user()->user_id,
            'ACCOUNT',
            'ADMIN_USER_PROVISIONED',
            'users',
            (string) $userId,
            'SUCCESS',
            ['role_code' => $validated['role_code']]
        );

        // Deliver the temporary password exactly once in a no-store response
        // body. It is never flashed to the session or old input, so it cannot
        // be replayed from session storage on a later request.
        $target = User::query()
            ->select([
                'user_id',
                'display_name',
                'email',
                'role_code',
                'is_active',
                'must_change_password',
                'student_number',
                'last_login_at_utc',
                'two_factor_confirmed_at',
                'created_at_utc',
            ])
            ->find($userId);

        abort_if($target === null, 404);

        return response()->view('admin.users.show', [
            'user' => $target,
            'temporaryPassword' => $temporaryPassword,
        ], 200)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function show(Request $request, int $user): View
    {
        $this->authorizeAdministrator($request);

        $target = User::query()
            ->select([
                'user_id',
                'display_name',
                'email',
                'role_code',
                'is_active',
                'must_change_password',
                'student_number',
                'last_login_at_utc',
                'two_factor_confirmed_at',
                'created_at_utc',
            ])
            ->find($user);

        abort_if($target === null, 404);

        return view('admin.users.show', ['user' => $target]);
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        $target = DB::table('users')->where('user_id', $user)->first();

        abort_if($target === null, 404);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'display_name' => ['required', 'string', 'max:160'],
            'role_code' => ['required', 'string', Rule::in(self::ROLE_ALLOWLIST)],
            'is_active' => ['required', 'boolean'],
            'student_number' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
            'current_password' => ['nullable', 'string'],
            'totp_code' => ['nullable', 'string', 'max:16'],
        ]);

        // Administrator accounts are bootstrap-only: an existing administrator
        // may keep their role, but nobody may be promoted to it here.
        if ($validated['role_code'] === 'ADMINISTRATOR' && $target->role_code !== 'ADMINISTRATOR') {
            return back()->withInput($request->except(['current_password', 'totp_code']))->withErrors([
                'role_code' => 'Administrator accounts are bootstrap-only and cannot be assigned here.',
            ]);
        }

        $normalizedStudentNumber = isset($validated['student_number']) ? trim((string) $validated['student_number']) : null;
        if ($normalizedStudentNumber === '') {
            $normalizedStudentNumber = null;
        }

        $targetStudentNumber = $target->student_number === null ? null : trim((string) $target->student_number);
        if ($targetStudentNumber === '') {
            $targetStudentNumber = null;
        }

        $normalizedReason = isset($validated['reason']) ? trim((string) $validated['reason']) : null;
        if ($normalizedReason === '') {
            $normalizedReason = null;
        }

        $changedFields = [];

        if (strtolower(trim((string) $validated['email'])) !== strtolower(trim((string) $target->email))) {
            $changedFields[] = 'email';
        }

        if ($normalizedStudentNumber !== $targetStudentNumber) {
            $changedFields[] = 'student_number';
        }

        if ($validated['role_code'] !== $target->role_code) {
            $changedFields[] = 'role_code';
        }

        if ((bool) $validated['is_active'] !== (bool) $target->is_active) {
            $changedFields[] = 'is_active';
        }

        if ((string) $validated['display_name'] !== (string) $target->display_name) {
            $changedFields[] = 'display_name';
        }

        $isSensitiveChange = $changedFields !== []
            && array_intersect($changedFields, ['email', 'student_number', 'role_code', 'is_active']) !== [];

        $totpStep = null;

        // Sensitive changes (email, student number, role, active status)
        // require fresh password + TOTP + reason, all checked before any
        // mutation. The TOTP step is only consumed inside the transaction
        // below, so a rejected update rolls the consumption back.
        if ($isSensitiveChange) {
            $errors = [];

            if ($normalizedReason === null) {
                $errors['reason'] = 'A reason is required for sensitive account changes.';
            }

            $currentPassword = (string) ($validated['current_password'] ?? '');

            if ($currentPassword === '' || ! Hash::check($currentPassword, $request->user()->password)) {
                $errors['current_password'] = 'Confirm your current password before making sensitive account changes.';
            }

            $totpCode = trim((string) ($request->input('totp_code') ?? ''));

            if ($totpCode === '') {
                $errors['totp_code'] = 'Enter the current code from your authenticator app for sensitive account changes.';
            } else {
                $actor = $request->user();
                $encryptedSecret = $actor->getRawOriginal('two_factor_secret');

                if (! is_string($encryptedSecret) || $encryptedSecret === '' || $actor->two_factor_confirmed_at === null) {
                    $errors['totp_code'] = 'Two-factor authentication is not set up on your administrator account.';
                } else {
                    try {
                        $secret = Crypt::decryptString($encryptedSecret);
                        $totpStep = $this->totp->verifyAndGetStep($secret, $totpCode);
                    } catch (Throwable) {
                        $totpStep = null;
                    }

                    if ($totpStep === null) {
                        $errors['totp_code'] = 'The authenticator code is invalid.';
                    }
                }
            }

            if ($errors !== []) {
                return back()->withInput($request->except(['current_password', 'totp_code']))->withErrors($errors);
            }
        }

        try {
            DB::transaction(function () use ($request, $target, $validated, $normalizedStudentNumber, $normalizedReason, $isSensitiveChange, $totpStep): void {
                if ($isSensitiveChange) {
                    DB::statement(
                        'EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?',
                        [$request->user()->user_id, $totpStep]
                    );
                }

                DB::statement(
                    'EXEC dbo.usp_UpdateUserAccount
                        @actor_user_id = ?, @user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @is_active = ?,
                        @student_number = ?, @reason = ?',
                    [
                        $request->user()->user_id,
                        $target->user_id,
                        $validated['email'],
                        $validated['display_name'],
                        $validated['role_code'],
                        $validated['is_active'] ? 1 : 0,
                        $normalizedStudentNumber,
                        $normalizedReason,
                    ]
                );
            });
        } catch (QueryException $e) {
            if ($isSensitiveChange && str_contains($e->getMessage(), 'TOTP step already consumed')) {
                return back()->withInput($request->except(['current_password', 'totp_code']))->withErrors([
                    'totp_code' => 'This authenticator code has already been used. Wait for the next code and try again.',
                ]);
            }

            return back()->withInput($request->except(['current_password', 'totp_code']))->withErrors([
                'account' => 'The change was rejected by account policy.',
            ]);
        }

        $this->audit->log(
            $request->user()->user_id,
            'ACCOUNT',
            'ADMIN_USER_UPDATED',
            'users',
            (string) $target->user_id,
            'SUCCESS',
            [
                'role_code' => $validated['role_code'],
                'is_active' => (bool) $validated['is_active'],
                'sensitive_change' => $isSensitiveChange,
                'changed_fields' => $changedFields,
                'reason_provided' => $normalizedReason !== null,
            ]
        );

        return redirect()->route('admin.users.show', $target->user_id)->with('status', 'Account updated.');
    }

    public function resetMfa(Request $request, int $user): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        $target = DB::table('users')->where('user_id', $user)->first();

        abort_if($target === null, 404);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $action = PasskeyStepUp::ACTION_ADMIN_MFA_RESET;

        if (! $this->stepUp->isVerified($request, $action, $target->user_id)) {
            if (! $this->stepUp->hasPendingFor($request, $action, $target->user_id)) {
                $this->stepUp->begin($request, $action, $target->user_id);
            }

            return back()->withInput()->withErrors([
                'passkey' => 'Passkey verification is required before resetting another user MFA.',
            ]);
        }

        $this->stepUp->consume($request, $action, $target->user_id);

        try {
            DB::transaction(function () use ($request, $target, $validated): void {
                DB::statement(
                    'EXEC dbo.usp_ResetUserMfa @actor_user_id = ?, @target_user_id = ?, @reason = ?',
                    [$request->user()->user_id, $target->user_id, $validated['reason']]
                );
            });
        } catch (QueryException) {
            return back()->withErrors(['reason' => 'The MFA reset could not be completed.']);
        }

        $this->audit->log(
            $request->user()->user_id,
            'SECURITY',
            'ADMIN_MFA_RESET',
            'users',
            (string) $target->user_id,
            'SUCCESS'
        );

        return redirect()->route('admin.users.show', $target->user_id)->with('status', 'User MFA was reset.');
    }

    private function authorizeAdministrator(Request $request): void
    {
        $user = $request->user();
        abort_unless($user !== null && Gate::forUser($user)->allows('viewAny', User::class), 403);
    }

    /**
     * Escape SQL Server LIKE wildcards so admin search treats % and _ and [
     * literally, using ESCAPE '\' in the query.
     */
    private function likePattern(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $term);

        return '%'.$escaped.'%';
    }
}
