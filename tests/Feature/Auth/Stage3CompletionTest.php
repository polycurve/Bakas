<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class Stage3CompletionTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    private function totpCode(string $secret): string
    {
        $google2fa = app(Google2FA::class);
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp($secret, $step);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, string>  $codes
     */
    private function totpUser(array $overrides = [], string $secret = 'JBSWY3DPEHPK3PXP', array $codes = ['AAAA-BBBB']): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => false,
        ], $overrides));

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode($codes)),
        ])->save();

        return $user;
    }

    public function test_password_reset_request_responds_generically_and_issues_token(): void
    {
        $user = User::factory()->create(['email' => 'syn.reset-request@example.test']);

        $this->get('/password/email')->assertOk();

        $response = $this->post('/password/email', ['email' => $user->email]);
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $unknown = $this->post('/password/email', ['email' => 'missing-synthetic@example.test']);
        $unknown->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'missing-synthetic@example.test']);
    }

    public function test_password_reset_updates_password_via_procedure_and_preserves_totp(): void
    {
        $user = $this->totpUser(['email' => 'syn.reset@example.test', 'must_change_password' => true]);

        $token = Password::createToken($user);

        $this->get('/password/reset?token='.$token.'&email='.urlencode($user->email))->assertOk();

        $response = $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Brand-New-Password-1!',
            'password_confirmation' => 'Brand-New-Password-1!',
        ]);

        $response->assertRedirect(route('login'));

        $fresh = User::find($user->user_id);
        $this->assertTrue(Hash::check('Brand-New-Password-1!', $fresh->password));
        $this->assertFalse($fresh->must_change_password);
        $this->assertNotNull($fresh->two_factor_secret);
        $this->assertNotNull($fresh->two_factor_confirmed_at);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_password_reset_rejects_an_invalid_token(): void
    {
        $user = User::factory()->create(['email' => 'syn.bad-token@example.test']);

        $response = $this->post('/password/reset', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'Brand-New-Password-1!',
            'password_confirmation' => 'Brand-New-Password-1!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', User::find($user->user_id)->password));
    }

    public function test_profile_security_page_renders_for_authenticated_user(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)->withSession($this->activeSession())
            ->get('/profile/security')
            ->assertOk()
            ->assertSee('Account security');
    }

    public function test_profile_password_change_requires_current_password_and_persists_via_procedure(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)->withSession($this->activeSession())
            ->patch('/profile/security/password', [
                'current_password' => 'wrong-password',
                'password' => 'New-Strong-Password-1!',
                'password_confirmation' => 'New-Strong-Password-1!',
            ])->assertSessionHasErrors('current_password');

        $this->actingAs($student)->withSession($this->activeSession())
            ->patch('/profile/security/password', [
                'current_password' => 'password',
                'password' => 'New-Strong-Password-1!',
                'password_confirmation' => 'New-Strong-Password-1!',
            ])->assertRedirect(route('profile.security'));

        $this->assertTrue(Hash::check('New-Strong-Password-1!', User::find($student->user_id)->password));
        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSWORD_CHANGED',
            'target_id' => (string) $student->user_id,
        ]);
    }

    public function test_recovery_code_rotation_replaces_codes(): void
    {
        $user = $this->totpUser(['email' => 'syn.rotate@example.test']);

        $this->actingAs($user)->withSession($this->activeSession())
            ->post('/profile/security/recovery-codes/rotate', ['current_password' => 'wrong-password'])
            ->assertSessionHasErrors('current_password');

        $response = $this->actingAs($user)->withSession($this->activeSession())
            ->post('/profile/security/recovery-codes/rotate', ['current_password' => 'password']);

        $response->assertRedirect(route('profile.security'));
        $response->assertSessionHas('recovery_codes');

        $stored = json_decode(Crypt::decryptString(User::find($user->user_id)->getRawOriginal('two_factor_recovery_codes')), true);

        $this->assertCount((int) config('bakas.auth.recovery_code_count'), $stored);
        $this->assertNotSame(['AAAA-BBBB'], $stored);
    }

    public function test_student_can_enroll_confirm_and_disable_optional_totp(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT', 'email' => 'syn.student-profile-totp@example.test']);

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/enrollment')
            ->assertRedirect(route('profile.security'));

        $secret = session('totp_enrollment_secret');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/confirm', ['code' => $this->totpCode($secret)])
            ->assertRedirect(route('profile.security'));

        $this->assertNotNull(User::find($student->user_id)->two_factor_confirmed_at);

        $this->actingAs($student)->withSession($this->activeSession())
            ->delete('/profile/security/totp', ['current_password' => 'password'])
            ->assertRedirect(route('profile.security'));

        $this->assertNull(User::find($student->user_id)->two_factor_confirmed_at);
    }

    public function test_staff_cannot_use_self_service_totp_endpoints(): void
    {
        $staff = $this->totpUser(['role_code' => 'INSTRUCTOR', 'email' => 'syn.staff-profile@example.test']);

        $this->actingAs($staff)->withSession($this->activeSession())
            ->post('/profile/security/totp/enrollment')
            ->assertSessionHasErrors('totp');

        $this->actingAs($staff)->withSession($this->activeSession())
            ->delete('/profile/security/totp', ['current_password' => 'password'])
            ->assertSessionHasErrors('totp');

        $this->assertNotNull(User::find($staff->user_id)->two_factor_confirmed_at);
    }

    public function test_non_administrators_cannot_access_admin_user_routes(): void
    {
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($instructor)->withSession($this->activeSession())->get('/admin/users')->assertForbidden();
        $this->actingAs($instructor)->withSession($this->activeSession())->get('/admin/users/create')->assertForbidden();
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/admin/users', ['email' => 'syn.nope@example.test', 'display_name' => 'Nope', 'role_code' => 'STUDENT'])
            ->assertForbidden();
    }

    public function test_administrator_can_create_account_with_temporary_password(): void
    {
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users')->assertOk();
        $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/create')->assertOk();

        $response = $this->actingAs($admin)->withSession($this->activeSession())->post('/admin/users', [
            'email' => 'syn.created@example.test',
            'display_name' => 'Synthetic Created',
            'role_code' => 'INSTRUCTOR',
            'reason' => 'Synthetic authorized request list',
        ]);

        $created = User::where('email', 'syn.created@example.test')->firstOrFail();

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertSessionMissing('temporary_password');
        $response->assertSee('Temporary password (shown once)');
        $this->assertTrue($created->must_change_password);
        $this->assertSame('INSTRUCTOR', $created->role_code);

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'USER_PROVISIONED',
            'target_id' => (string) $created->user_id,
        ]);

        $this->actingAs($admin)->withSession($this->activeSession())->post('/admin/users', [
            'email' => 'syn.created@example.test',
            'display_name' => 'Duplicate',
            'role_code' => 'INSTRUCTOR',
        ])->assertSessionHasErrors('email');
    }

    public function test_administrator_role_change_requires_password_confirmation_and_self_change_is_blocked(): void
    {
        $admin = User::factory()->create([
            'role_code' => 'ADMINISTRATOR',
            'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
        ]);
        $target = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($admin)->withSession($this->activeSession())->patch('/admin/users/'.$target->user_id, [
            'email' => $target->email,
            'display_name' => $target->display_name,
            'role_code' => 'REGISTRAR',
            'is_active' => 1,
        ])->assertSessionHasErrors('current_password');

        $this->assertSame('STUDENT', User::find($target->user_id)->role_code);

        $this->actingAs($admin)->withSession($this->activeSession())->patch('/admin/users/'.$target->user_id, [
            'email' => $target->email,
            'display_name' => $target->display_name,
            'role_code' => 'REGISTRAR',
            'is_active' => 1,
            'current_password' => 'password',
            'totp_code' => $this->totpCode('JBSWY3DPEHPK3PXP'),
            'reason' => 'Synthetic role update',
        ])->assertRedirect(route('admin.users.show', $target->user_id));

        $this->assertSame('REGISTRAR', User::find($target->user_id)->role_code);

        // The successful sensitive change consumed the current TOTP step, so the
        // self-change attempt uses the next step to reach the account-policy check.
        $google2fa = app(Google2FA::class);
        $nextStepCode = (string) $google2fa->oathTotp('JBSWY3DPEHPK3PXP', (int) $google2fa->getTimestamp() + 1);

        $this->actingAs($admin)->withSession($this->activeSession())->patch('/admin/users/'.$admin->user_id, [
            'email' => $admin->email,
            'display_name' => $admin->display_name,
            'role_code' => 'STUDENT',
            'is_active' => 1,
            'current_password' => 'password',
            'totp_code' => $nextStepCode,
            'reason' => 'Synthetic self-change attempt',
        ])->assertSessionHasErrors('account');

        $this->assertSame('ADMINISTRATOR', User::find($admin->user_id)->role_code);
    }

    public function test_mfa_reset_requires_passkey_step_up_and_resets_when_verified(): void
    {
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);
        $target = $this->totpUser(['role_code' => 'INSTRUCTOR', 'email' => 'syn.mfa-target@example.test']);

        DB::table('passkeys')->insert([
            'user_id' => $target->user_id,
            'name' => 'Synthetic key',
            'credential_id' => 'cred-mfa-'.uniqid(),
            'credential' => json_encode(['id' => 'x']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->post('/admin/users/'.$target->user_id.'/mfa-reset', ['reason' => 'Synthetic lost device'])
            ->assertSessionHasErrors('passkey');

        $this->assertNotNull(User::find($target->user_id)->two_factor_confirmed_at);
        $this->assertDatabaseCount('passkeys', 1);

        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => 'admin.mfa_reset',
                'target_id' => (string) $target->user_id,
                'nonce' => 'synthetic-nonce',
                'user_id' => $admin->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($admin)->withSession($stepUpSession)
            ->post('/admin/users/'.$target->user_id.'/mfa-reset', ['reason' => 'Synthetic lost device'])
            ->assertRedirect(route('admin.users.show', $target->user_id));

        $this->assertNull(User::find($target->user_id)->two_factor_confirmed_at);
        $this->assertDatabaseCount('passkeys', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'MFA_RESET',
            'target_id' => (string) $target->user_id,
        ]);
    }

    public function test_passkey_endpoints_are_restricted_to_registrar_and_administrator(): void
    {
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->postJson('/profile/security/passkeys/options')
            ->assertForbidden();

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->postJson('/profile/security/passkeys/confirm/options')
            ->assertForbidden();
    }

    public function test_registrar_can_request_passkey_registration_options(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $response = $this->actingAs($registrar)->withSession($this->activeSession())
            ->postJson('/profile/security/passkeys/options');

        $response->assertOk()->assertJsonStructure(['options']);
        $this->assertNotEmpty(session('passkey.registration_options'));
    }

    public function test_passkey_destroy_requires_ownership(): void
    {
        $registrarA = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $registrarB = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $passkeyId = DB::table('passkeys')->insertGetId([
            'user_id' => $registrarA->user_id,
            'name' => 'Synthetic key A',
            'credential_id' => 'cred-own-'.uniqid(),
            'credential' => json_encode(['id' => 'a']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($registrarB)->withSession($this->activeSession())
            ->delete('/profile/security/passkeys/'.$passkeyId)
            ->assertForbidden();

        $this->assertDatabaseHas('passkeys', ['id' => $passkeyId]);

        $this->actingAs($registrarA)->withSession($this->activeSession())
            ->delete('/profile/security/passkeys/'.$passkeyId)
            ->assertRedirect(route('profile.security'));

        $this->assertDatabaseMissing('passkeys', ['id' => $passkeyId]);
    }

    public function test_passkey_step_up_returns_conflict_without_pending_action(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->postJson('/profile/security/passkeys/confirm/options')
            ->assertStatus(409);
    }

    public function test_login_events_are_written_to_audit_logs(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT', 'email' => 'syn.audit-login@example.test']);

        $this->post('/login', ['email' => $student->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'LOGIN_FAILED',
            'result' => 'FAILURE',
        ]);

        $this->post('/login', ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'LOGIN_SUCCESS',
            'target_id' => (string) $student->user_id,
        ]);
    }
}
