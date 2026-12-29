<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * P0-11: Administrator accounts are bootstrap-only, temporary passwords are
 * delivered once with no-store (never session/old input), and sensitive
 * account updates require fresh password + TOTP + reason with audit.
 */
class BootstrapAdminAndSensitiveUpdateTest extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    /**
     * @return array<string, int>
     */
    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, $step);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function totpAdmin(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => 'ADMINISTRATOR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now('UTC'),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ], $overrides));

        return User::find($user->user_id);
    }

    private function expectSqlError(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected SQL error containing [{$needle}] was not thrown.");
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    public function test_administrator_role_is_bootstrap_only_in_ui_and_procedures(): void
    {
        $admin = $this->totpAdmin();
        $target = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->get('/admin/users/create')
            ->assertOk()
            ->assertDontSee('value="ADMINISTRATOR"', false);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->post('/admin/users', [
                'email' => 'syn.p011-admin-attempt@bakas.test',
                'display_name' => 'Synthetic Admin Attempt',
                'role_code' => 'ADMINISTRATOR',
                'reason' => 'Synthetic attempt',
            ])->assertSessionHasErrors('role_code');

        $this->assertSame(0, DB::table('users')->where('email', 'syn.p011-admin-attempt@bakas.test')->count());

        // Direct procedure calls cannot mint or promote an Administrator either.
        $this->expectSqlError('Administrator accounts are bootstrap-only', function () use ($admin) {
            DB::transaction(fn () => DB::select(
                'DECLARE @uid BIGINT;
                 EXEC dbo.usp_ProvisionUser
                    @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?,
                    @user_id = @uid OUTPUT;
                 SELECT @uid AS user_id;',
                [$admin->user_id, 'syn.p011-proc-admin@bakas.test', 'Synthetic Proc Admin', 'ADMINISTRATOR', Hash::make('Temp-Password-123!')]
            ));
        });
        $this->assertSame(0, DB::table('users')->where('email', 'syn.p011-proc-admin@bakas.test')->count());

        // UI cannot promote an existing account to Administrator.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $target->email,
                'display_name' => $target->display_name,
                'role_code' => 'ADMINISTRATOR',
                'is_active' => 1,
                'current_password' => 'password',
                'totp_code' => $this->totpCode(),
                'reason' => 'Synthetic promotion attempt',
            ])->assertSessionHasErrors('role_code');
        $this->assertSame('STUDENT', DB::table('users')->where('user_id', $target->user_id)->value('role_code'));

        $this->expectSqlError('Administrator accounts are bootstrap-only', function () use ($admin, $target) {
            DB::transaction(fn () => DB::statement(
                'EXEC dbo.usp_UpdateUserAccount
                    @actor_user_id = ?, @user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @is_active = ?, @reason = ?',
                [$admin->user_id, $target->user_id, $target->email, $target->display_name, 'ADMINISTRATOR', 1, 'Synthetic promotion attempt']
            ));
        });
        $this->assertSame('STUDENT', DB::table('users')->where('user_id', $target->user_id)->value('role_code'));
    }

    public function test_temp_password_is_one_time_no_store_and_never_in_session_or_old_input(): void
    {
        $admin = $this->totpAdmin();
        $email = 'syn.p011-created@bakas.test';

        $response = $this->actingAs($admin)->withSession($this->activeSession())
            ->post('/admin/users', [
                'email' => $email,
                'display_name' => 'Synthetic P011 Created',
                'role_code' => 'INSTRUCTOR',
                'reason' => 'Synthetic creation',
            ]);

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $response->assertSee('Temporary password (shown once)');

        $created = DB::table('users')->where('email', $email)->first();
        $this->assertNotNull($created);

        // The temporary password was rendered once and not persisted anywhere.
        $this->assertTrue(preg_match('/<code>([^<]+)<\/code>/', (string) $response->getContent(), $matches) === 1);
        $temporaryPassword = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertNotSame('', $temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, (string) $created->password));

        $this->assertNull(session('temporary_password'));
        $this->assertArrayNotHasKey('temporary_password', session()->all());
        $this->assertArrayNotHasKey('temporary_password', (array) session()->getOldInput());

        // A fresh visit to the account page never shows it again.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->get('/admin/users/'.$created->user_id)
            ->assertOk()
            ->assertDontSee($temporaryPassword);

        // Creation is audited once at each layer, without the secret.
        $adminAudit = DB::table('audit_logs')
            ->where('event_name', 'ADMIN_USER_PROVISIONED')
            ->where('target_id', (string) $created->user_id)
            ->get();
        $this->assertCount(1, $adminAudit);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_name', 'USER_PROVISIONED')
            ->where('target_id', (string) $created->user_id)
            ->count());
        $this->assertStringNotContainsString($temporaryPassword, (string) $adminAudit[0]->details_json);
    }

    public function test_sensitive_email_and_student_number_updates_require_password_totp_and_reason(): void
    {
        $admin = $this->totpAdmin();
        $target = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.p011-target@bakas.test',
            'student_number' => 'SYN-P011-OLD',
        ]);

        $payload = [
            'email' => 'syn.p011-target-new@bakas.test',
            'display_name' => $target->display_name,
            'role_code' => 'STUDENT',
            'is_active' => 1,
            'student_number' => 'SYN-P011-NEW',
            'reason' => 'Synthetic correction with documented request',
        ];

        // Missing every proof: all three are required together.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, array_merge($payload, ['reason' => '']))
            ->assertSessionHasErrors(['current_password', 'totp_code', 'reason']);
        $this->assertSame('syn.p011-target@bakas.test', DB::table('users')->where('user_id', $target->user_id)->value('email'));

        // Wrong password.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, $payload + [
                'current_password' => 'wrong-password',
                'totp_code' => $this->totpCode(),
            ])->assertSessionHasErrors('current_password');

        // Wrong TOTP.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, $payload + [
                'current_password' => 'password',
                'totp_code' => '000000',
            ])->assertSessionHasErrors('totp_code');

        // Missing reason.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, array_merge($payload, [
                'reason' => '',
                'current_password' => 'password',
                'totp_code' => $this->totpCode(),
            ]))->assertSessionHasErrors('reason');

        $this->assertSame('syn.p011-target@bakas.test', DB::table('users')->where('user_id', $target->user_id)->value('email'));

        // Fresh password + TOTP + reason succeeds and is audited with changed fields.
        $acceptedCode = $this->totpCode();
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, $payload + [
                'current_password' => 'password',
                'totp_code' => $acceptedCode,
            ])->assertRedirect(route('admin.users.show', $target->user_id));

        $fresh = DB::table('users')->where('user_id', $target->user_id)->first();
        $this->assertSame('syn.p011-target-new@bakas.test', $fresh->email);
        $this->assertSame('SYN-P011-NEW', $fresh->student_number);

        $audit = DB::table('audit_logs')
            ->where('event_name', 'ADMIN_USER_UPDATED')
            ->where('target_id', (string) $target->user_id)
            ->orderByDesc('audit_log_id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->user_id, (int) $audit->actor_user_id);
        $details = json_decode((string) $audit->details_json, true);
        $this->assertTrue($details['sensitive_change']);
        $this->assertContains('email', $details['changed_fields']);
        $this->assertContains('student_number', $details['changed_fields']);
        $this->assertNotContains('password', $details['changed_fields']);

        // Reusing the same TOTP step for another sensitive change is rejected.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $fresh->email,
                'display_name' => $fresh->display_name,
                'role_code' => 'STUDENT',
                'is_active' => 1,
                'student_number' => 'SYN-P011-REPLAY',
                'reason' => 'Synthetic replay attempt',
                'current_password' => 'password',
                'totp_code' => $acceptedCode,
            ])->assertSessionHasErrors('totp_code');
        $this->assertSame('SYN-P011-NEW', DB::table('users')->where('user_id', $target->user_id)->value('student_number'));
    }

    public function test_corrupt_totp_secret_yields_validation_error_not_server_error(): void
    {
        // Regression (S-2 PHPStan catch-class finding): the sensitive-update
        // controller caught an unimported `Throwable`, so a decrypt failure
        // escaped as a 500 instead of the "code is invalid" validation error.
        $admin = $this->totpAdmin(['two_factor_secret' => 'not-a-valid-ciphertext-payload']);
        $target = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.p011-corrupt-target@bakas.test',
        ]);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, [
                'email' => 'syn.p011-corrupt-changed@bakas.test',
                'display_name' => $target->display_name,
                'role_code' => 'STUDENT',
                'is_active' => 1,
                'current_password' => 'password',
                'totp_code' => '123456',
                'reason' => 'Synthetic corrupt-secret attempt',
            ])->assertSessionHasErrors('totp_code');

        $this->assertSame('syn.p011-corrupt-target@bakas.test', DB::table('users')->where('user_id', $target->user_id)->value('email'));
    }

    public function test_non_sensitive_display_name_update_needs_no_proof_and_rejected_sensitive_update_does_not_consume_totp(): void
    {
        $admin = $this->totpAdmin();
        $target = User::factory()->create(['role_code' => 'STUDENT']);

        // A rejected sensitive change (self role change) must roll back TOTP consumption.
        $code = $this->totpCode();
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$admin->user_id, [
                'email' => $admin->email,
                'display_name' => $admin->display_name,
                'role_code' => 'STUDENT',
                'is_active' => 1,
                'reason' => 'Synthetic self-change attempt',
                'current_password' => 'password',
                'totp_code' => $code,
            ])->assertSessionHasErrors('account');

        // The same TOTP code is still usable for a legitimate sensitive update.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $target->email,
                'display_name' => $target->display_name,
                'role_code' => 'REGISTRAR',
                'is_active' => 1,
                'reason' => 'Synthetic role update',
                'current_password' => 'password',
                'totp_code' => $code,
            ])->assertRedirect(route('admin.users.show', $target->user_id));
        $this->assertSame('REGISTRAR', DB::table('users')->where('user_id', $target->user_id)->value('role_code'));

        // A non-sensitive display-name-only change requires no proof fields.
        $this->actingAs($admin)->withSession($this->activeSession())
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $target->email,
                'display_name' => 'Synthetic Renamed Registrar',
                'role_code' => 'REGISTRAR',
                'is_active' => 1,
            ])->assertRedirect(route('admin.users.show', $target->user_id));
        $this->assertSame('Synthetic Renamed Registrar', DB::table('users')->where('user_id', $target->user_id)->value('display_name'));
    }
}
