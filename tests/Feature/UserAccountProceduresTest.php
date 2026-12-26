<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserAccountProceduresTest extends TestCase
{
    use DatabaseMigrations;

    private function makeAdmin(): User
    {
        return User::factory()->create(['role_code' => 'ADMINISTRATOR']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{user_id: int, person_key: string}
     */
    private function provision(User $actor, array $overrides = []): array
    {
        $params = array_merge([
            'email' => 'synthetic.instructor@example.test',
            'display_name' => 'Synthetic Instructor',
            'role_code' => 'INSTRUCTOR',
            'password_hash' => Hash::make('Initial-Password-1!'),
            'department_id' => null,
            'student_number' => null,
        ], $overrides);

        $rows = $this->tx(fn () => DB::select(
            'DECLARE @uid BIGINT, @pk UNIQUEIDENTIFIER;
             EXEC dbo.usp_ProvisionUser
                @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?,
                @department_id = ?, @student_number = ?,
                @user_id = @uid OUTPUT, @new_person_key = @pk OUTPUT;
             SELECT @uid AS user_id, @pk AS person_key;',
            [
                $actor->user_id,
                $params['email'],
                $params['display_name'],
                $params['role_code'],
                $params['password_hash'],
                $params['department_id'],
                $params['student_number'],
            ]
        ));

        return [
            'user_id' => (int) $rows[0]->user_id,
            'person_key' => (string) $rows[0]->person_key,
        ];
    }

    private function tx(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    private function assertSqlError(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected SQL error containing [{$needle}] was not thrown.");
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    private function rowVersionHexOf(int $userId): string
    {
        $binary = (string) DB::selectOne('SELECT row_version FROM dbo.users WHERE user_id = ?', [$userId])->row_version;

        return '0x'.bin2hex($binary);
    }

    /**
     * T-SQL does not allow expressions as EXEC parameter values, and binary
     * rowversion values cannot be bound as strings; convert the hex form in a
     * variable first.
     */
    private function confirmTotp(int $userId, string $codes, string $rowVersionHex): void
    {
        $this->tx(fn () => DB::statement(
            'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
             EXEC dbo.usp_ConfirmUserTwoFactor @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv;',
            [$rowVersionHex, $userId, $userId, $codes]
        ));
    }

    private function replaceRecoveryCodes(int $userId, string $codes, string $rowVersionHex): void
    {
        $this->tx(fn () => DB::statement(
            'DECLARE @rv BINARY(8) = CONVERT(BINARY(8), ?, 1);
             EXEC dbo.usp_ReplaceRecoveryCodes @actor_user_id = ?, @user_id = ?, @two_factor_recovery_codes = ?, @expected_row_version = @rv;',
            [$rowVersionHex, $userId, $userId, $codes]
        ));
    }

    public function test_admin_can_provision_user_with_must_change_password_and_audit(): void
    {
        $admin = $this->makeAdmin();

        $result = $this->provision($admin, ['email' => 'syn.new-staff@example.test']);

        $user = User::find($result['user_id']);

        $this->assertNotNull($user);
        $this->assertSame('INSTRUCTOR', $user->role_code);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);
        $this->assertNotEmpty($result['person_key']);

        $this->assertDatabaseHas('audit_logs', [
            'event_category' => 'ACCOUNT',
            'event_name' => 'USER_PROVISIONED',
            'target_type' => 'users',
            'target_id' => (string) $result['user_id'],
            'result' => 'SUCCESS',
        ]);
    }

    public function test_only_an_active_administrator_can_provision_accounts(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->assertSqlError(
            'Actor is not an active authorized user',
            fn () => $this->provision($student, ['email' => 'syn.not-admin@example.test'])
        );

        $inactiveAdmin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'is_active' => false]);

        $this->assertSqlError(
            'Actor is not an active authorized user',
            fn () => $this->provision($inactiveAdmin, ['email' => 'syn.inactive-admin@example.test'])
        );
    }

    public function test_provision_rejects_non_allowlisted_role_and_duplicate_email(): void
    {
        $admin = $this->makeAdmin();

        $this->assertSqlError(
            'Role code is not allowlisted',
            fn () => $this->provision($admin, ['email' => 'syn.bad-role@example.test', 'role_code' => 'SUPERADMIN'])
        );

        $this->provision($admin, ['email' => 'syn.dup@example.test']);

        $this->assertSqlError(
            'An account with this email already exists',
            fn () => $this->provision($admin, ['email' => 'syn.dup@example.test'])
        );
    }

    public function test_administrator_cannot_change_own_role_or_active_status(): void
    {
        $admin = $this->makeAdmin();

        $this->assertSqlError(
            'Administrators cannot change their own role or active status',
            fn () => $this->tx(fn () => DB::statement(
                'EXEC dbo.usp_UpdateUserAccount
                    @actor_user_id = ?, @user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @is_active = ?',
                [$admin->user_id, $admin->user_id, $admin->email, $admin->display_name, 'STUDENT', 1]
            ))
        );

        $this->assertSqlError(
            'Administrators cannot change their own role or active status',
            fn () => $this->tx(fn () => DB::statement(
                'EXEC dbo.usp_UpdateUserAccount
                    @actor_user_id = ?, @user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @is_active = ?',
                [$admin->user_id, $admin->user_id, $admin->email, $admin->display_name, 'ADMINISTRATOR', 0]
            ))
        );
    }

    public function test_totp_secret_confirmation_and_replay_protection(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->provision($admin, ['email' => 'syn.totp@example.test', 'role_code' => 'INSTRUCTOR']);
        $uid = $target['user_id'];

        $this->tx(fn () => DB::statement(
            'EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?',
            [$uid, $uid, 'synthetic-secret-ciphertext']
        ));

        $this->confirmTotp($uid, 'synthetic-recovery-codes', $this->rowVersionHexOf($uid));

        $user = User::find($uid);
        $this->assertNotNull($user->two_factor_confirmed_at);

        $step = 60000;
        $this->tx(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$uid, $step]));

        $this->assertSqlError(
            'TOTP step already consumed or stale',
            fn () => $this->tx(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$uid, $step]))
        );

        $this->assertSqlError(
            'TOTP step already consumed or stale',
            fn () => $this->tx(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$uid, $step - 1]))
        );

        $this->tx(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$uid, $step + 1]));
    }

    public function test_student_can_disable_optional_totp_but_staff_cannot(): void
    {
        $admin = $this->makeAdmin();

        $student = $this->provision($admin, ['email' => 'syn.student-totp@example.test', 'role_code' => 'STUDENT']);
        $sid = $student['user_id'];
        $this->tx(fn () => DB::statement('EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?', [$sid, $sid, 'secret']));
        $this->confirmTotp($sid, 'codes', $this->rowVersionHexOf($sid));
        $this->tx(fn () => DB::statement('EXEC dbo.usp_DisableUserTwoFactor @actor_user_id = ?, @user_id = ?', [$sid, $sid]));

        $this->assertNull(User::find($sid)->two_factor_confirmed_at);

        $instructor = $this->provision($admin, ['email' => 'syn.staff-totp@example.test', 'role_code' => 'INSTRUCTOR']);
        $tid = $instructor['user_id'];
        $this->tx(fn () => DB::statement('EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?', [$tid, $tid, 'secret']));
        $this->confirmTotp($tid, 'codes', $this->rowVersionHexOf($tid));

        $this->assertSqlError(
            'Only students may disable optional TOTP',
            fn () => $this->tx(fn () => DB::statement('EXEC dbo.usp_DisableUserTwoFactor @actor_user_id = ?, @user_id = ?', [$tid, $tid]))
        );
    }

    public function test_reset_user_mfa_clears_totp_and_revokes_passkeys(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->provision($admin, ['email' => 'syn.reset@example.test', 'role_code' => 'REGISTRAR']);
        $tid = $target['user_id'];

        $this->tx(fn () => DB::statement('EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?', [$tid, $tid, 'secret']));
        $this->confirmTotp($tid, 'codes', $this->rowVersionHexOf($tid));

        DB::table('passkeys')->insert([
            'user_id' => $tid,
            'name' => 'Synthetic key',
            'credential_id' => 'cred-'.Str::random(12),
            'credential' => json_encode(['id' => 'x', 'type' => 'public-key']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->tx(fn () => DB::statement(
            'EXEC dbo.usp_ResetUserMfa @actor_user_id = ?, @target_user_id = ?, @reason = ?',
            [$admin->user_id, $tid, 'Synthetic lost-device drill']
        ));

        $user = User::find($tid);
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertDatabaseCount('passkeys', 0);

        $this->assertDatabaseHas('audit_logs', [
            'event_category' => 'SECURITY',
            'event_name' => 'MFA_RESET',
            'target_id' => (string) $tid,
        ]);

        $this->assertSqlError(
            'Administrators must use their own settings',
            fn () => $this->tx(fn () => DB::statement('EXEC dbo.usp_ResetUserMfa @actor_user_id = ?, @target_user_id = ?, @reason = ?', [$admin->user_id, $admin->user_id, 'Synthetic reason']))
        );

        $this->assertSqlError(
            'Actor is not an active authorized user',
            fn () => $this->tx(fn () => DB::statement('EXEC dbo.usp_ResetUserMfa @actor_user_id = ?, @target_user_id = ?, @reason = ?', [$tid, $admin->user_id, 'Synthetic reason']))
        );
    }

    public function test_recovery_code_replacement_uses_rowversion_compare_and_set(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->provision($admin, ['email' => 'syn.recovery@example.test', 'role_code' => 'INSTRUCTOR']);
        $uid = $target['user_id'];

        $this->tx(fn () => DB::statement('EXEC dbo.usp_SetUserTwoFactorSecret @actor_user_id = ?, @user_id = ?, @two_factor_secret = ?', [$uid, $uid, 'secret']));
        $this->confirmTotp($uid, 'initial-codes', $this->rowVersionHexOf($uid));

        $stale = $this->rowVersionHexOf($uid);

        $this->assertSqlError(
            'Recovery-code rotation conflicted',
            fn () => $this->replaceRecoveryCodes($uid, 'replacement-codes', '0x0000000000000000')
        );

        $this->replaceRecoveryCodes($uid, 'replacement-codes', $stale);

        $this->assertSame('replacement-codes', User::find($uid)->two_factor_recovery_codes);

        $this->assertSqlError(
            'Recovery-code rotation conflicted',
            fn () => $this->replaceRecoveryCodes($uid, 'third-codes', $stale)
        );
    }

    public function test_update_password_hash_clears_must_change_password_flag(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->provision($admin, ['email' => 'syn.password@example.test']);
        $uid = $target['user_id'];

        $this->assertTrue(User::find($uid)->must_change_password);

        $this->tx(fn () => DB::statement(
            'EXEC dbo.usp_UpdatePasswordHash @user_id = ?, @password_hash = ?, @actor_user_id = ?, @clear_must_change_password = ?',
            [$uid, Hash::make('New-Password-9!'), $uid, 1]
        ));

        $user = User::find($uid);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('New-Password-9!', $user->password));

        $this->assertDatabaseHas('audit_logs', [
            'event_category' => 'AUTH',
            'event_name' => 'PASSWORD_UPDATED',
            'target_id' => (string) $uid,
        ]);
    }

    public function test_update_last_login_sets_timestamp(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->provision($admin, ['email' => 'syn.login@example.test']);
        $uid = $target['user_id'];

        $this->assertNull(User::find($uid)->last_login_at_utc);

        $this->tx(fn () => DB::statement('EXEC dbo.usp_UpdateLastLogin @user_id = ?', [$uid]));

        $this->assertNotNull(User::find($uid)->last_login_at_utc);
    }
}
