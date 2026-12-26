<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\PasskeyStepUp;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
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

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PasskeyStepUp $stepUp,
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
                $query->where(function ($where) use ($q): void {
                    $where->where('email', 'like', "%{$q}%")
                        ->orWhere('display_name', 'like', "%{$q}%")
                        ->orWhere('student_number', 'like', "%{$q}%");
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

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'display_name' => ['required', 'string', 'max:160'],
            'role_code' => ['required', 'string', Rule::in(self::ROLE_ALLOWLIST)],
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

        return redirect()->route('admin.users.show', $userId)
            ->with('status', 'Account created. Share the temporary password securely; the user must change it at first login.')
            ->with('temporary_password', $temporaryPassword);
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
        ]);

        $isSensitiveChange = $validated['role_code'] !== $target->role_code
            || (bool) $validated['is_active'] !== (bool) $target->is_active;

        // Sensitive role/scope/status changes require fresh password confirmation.
        if ($isSensitiveChange) {
            $currentPassword = (string) ($validated['current_password'] ?? '');

            if ($currentPassword === '' || ! Hash::check($currentPassword, $request->user()->password)) {
                return back()->withInput()->withErrors([
                    'current_password' => 'Confirm your password before changing the account role or active status.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($request, $target, $validated): void {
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
                        $validated['student_number'] ?? null,
                        $validated['reason'] ?? null,
                    ]
                );
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors([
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
            if (! $this->stepUp->hasPending($request)) {
                $this->stepUp->begin($request, $action, $target->user_id);
            }

            return back()->withErrors([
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
        abort_unless($request->user()?->role_code === 'ADMINISTRATOR', 403);
    }
}
