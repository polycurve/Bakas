<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * P1-04: login enumeration hardening (dummy password check, account/global
 * throttles) and audit coverage for security events with IP/user-agent.
 */
class LoginAuditThrottleTest extends TestCase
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

    private function rfc6238(string $secret, int $step): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $char) {
            $bits .= str_pad(decbin((int) strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $key .= chr(bindec(substr($bits, $i, 8)));
        }
        $binary = pack('N*', 0).pack('N*', $step);
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000;

        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    private function totpStaff(string $email = 'syn.p104-totp@example.test'): array
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $user = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'email' => $email,
            'must_change_password' => false,
        ]);
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB', 'CCCC-DDDD'])),
            'last_totp_step' => null,
        ])->save();

        return [$user, $secret];
    }

    public function test_dummy_password_hash_is_a_cost_12_bcrypt_hash_that_matches_nothing(): void
    {
        $hash = LoginController::dummyPasswordHash();

        $this->assertStringStartsWith('$2y$12$', $hash);
        $this->assertFalse(Hash::check('password', $hash));
        $this->assertFalse(Hash::check('bakas-dummy-password-never-used', $hash));
    }

    public function test_unknown_email_failure_audit_captures_ip_user_agent_and_correlation(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55'])
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/1.0')
            ->post('/login', ['email' => 'nobody@bakas.test', 'password' => 'WrongPassword123!'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);

        $row = DB::table('audit_logs')->where('event_name', 'LOGIN_FAILED')->orderByDesc('audit_log_id')->first();
        $this->assertNotNull($row);
        $this->assertSame('192.0.2.55', $row->ip_address);
        $this->assertSame('BAKAS-Test-Agent/1.0', $row->user_agent);
        $this->assertNotNull($row->correlation_id);
    }

    public function test_account_level_throttle_blocks_failures_across_different_ips(): void
    {
        config([
            'bakas.auth.max_login_attempts' => 10,
            'bakas.auth.account_max_login_attempts' => 2,
            'bakas.auth.global_max_login_attempts' => 100,
        ]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'email' => 'syn.account-throttle@example.test']);

        foreach (['192.0.2.1', '192.0.2.2'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/login', ['email' => $student->email, 'password' => 'WrongPassword123!'])
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        // Correct password from yet another IP is still blocked by the account-level throttle.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3'])
            ->post('/login', ['email' => $student->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString('Too many login attempts', (string) session('errors')->first('email'));
        $this->assertDatabaseHas('audit_logs', ['event_name' => 'LOGIN_THROTTLED', 'result' => 'FAILURE']);
    }

    public function test_global_ip_throttle_blocks_many_different_emails(): void
    {
        config([
            'bakas.auth.max_login_attempts' => 10,
            'bakas.auth.account_max_login_attempts' => 100,
            'bakas.auth.global_max_login_attempts' => 2,
        ]);

        foreach (['a', 'b'] as $suffix) {
            $this->post('/login', ['email' => "ghost-{$suffix}@bakas.test", 'password' => 'WrongPassword123!'])
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }

        $this->post('/login', ['email' => 'ghost-c@bakas.test', 'password' => 'WrongPassword123!'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Too many login attempts', (string) session('errors')->first('email'));
    }

    public function test_two_factor_failures_and_recovery_code_use_are_audited(): void
    {
        [$staff, $secret] = $this->totpStaff();

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $staleCode = $this->rfc6238($secret, intdiv(time(), 30) - 10);

        $this->withHeader('User-Agent', 'BAKAS-Test-Agent/2.0')
            ->post('/two-factor-challenge', ['code' => $staleCode])
            ->assertSessionHasErrors('code');

        $failed = DB::table('audit_logs')->where('event_name', 'TWO_FACTOR_FAILED')->orderByDesc('audit_log_id')->first();
        $this->assertNotNull($failed);
        $this->assertSame('FAILURE', $failed->result);
        $this->assertSame($staff->user_id, (int) $failed->actor_user_id);
        $this->assertSame('BAKAS-Test-Agent/2.0', $failed->user_agent);
        $this->assertStringContainsString('invalid_code', (string) $failed->details_json);

        // Valid recovery code succeeds and is audited.
        $this->post('/two-factor-challenge', ['recovery_code' => 'AAAA-BBBB'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'RECOVERY_CODE_USED',
            'result' => 'SUCCESS',
            'actor_user_id' => $staff->user_id,
        ]);
    }

    public function test_password_reset_request_completion_and_failure_are_audited(): void
    {
        $user = User::factory()->create(['role_code' => 'STUDENT', 'email' => 'syn.p104-reset@example.test']);

        $this->post('/password/email', ['email' => $user->email])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSWORD_RESET_REQUESTED',
            'actor_user_id' => $user->user_id,
        ]);

        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-Password-123!',
            'password_confirmation' => 'New-Password-123!',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSWORD_RESET_COMPLETED',
            'actor_user_id' => $user->user_id,
        ]);

        $this->post('/password/reset', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'Another-Password-123!',
            'password_confirmation' => 'Another-Password-123!',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'PASSWORD_RESET_FAILED',
            'result' => 'FAILURE',
        ]);
    }

    public function test_totp_enrollment_and_disable_actions_are_audited(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/enrollment')
            ->assertRedirect(route('profile.security'));

        $secret = (string) session('totp_enrollment_secret');
        $step = intdiv(time(), 30);
        if (time() % 30 >= 27) {
            sleep(30 - (time() % 30) + 1);
            $step = intdiv(time(), 30);
        }

        $this->actingAs($student)->withSession($this->activeSession())
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/3.0')
            ->post('/profile/security/totp/confirm', ['code' => $this->rfc6238($secret, $step)])
            ->assertRedirect(route('profile.security'));

        $enrolled = DB::table('audit_logs')->where('event_name', 'TOTP_ENROLLED')->orderByDesc('audit_log_id')->first();
        $this->assertNotNull($enrolled);
        $this->assertSame($student->user_id, (int) $enrolled->actor_user_id);
        $this->assertSame('BAKAS-Test-Agent/3.0', $enrolled->user_agent);
        $this->assertNotNull($enrolled->ip_address);

        $this->actingAs($student)->withSession($this->activeSession())
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/3.0')
            ->delete('/profile/security/totp', ['current_password' => 'password'])
            ->assertRedirect(route('profile.security'));

        $disabled = DB::table('audit_logs')->where('event_name', 'TOTP_DISABLED')->orderByDesc('audit_log_id')->first();
        $this->assertNotNull($disabled);
        $this->assertSame($student->user_id, (int) $disabled->actor_user_id);
        $this->assertStringContainsString('profile', (string) $disabled->details_json);
    }

    public function test_admin_account_actions_are_audited_with_http_context(): void
    {
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);
        $target = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/4.0')
            ->post('/admin/users', [
                'email' => 'syn.p104-admin-created@bakas.test',
                'display_name' => 'Synthetic P104 Created',
                'role_code' => 'INSTRUCTOR',
            ])->assertRedirect();

        $created = DB::table('audit_logs')->where('event_name', 'ADMIN_USER_PROVISIONED')->orderByDesc('audit_log_id')->first();
        $this->assertNotNull($created);
        $this->assertSame($admin->user_id, (int) $created->actor_user_id);
        $this->assertSame('BAKAS-Test-Agent/4.0', $created->user_agent);
        $this->assertNotNull($created->ip_address);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/4.0')
            ->patch('/admin/users/'.$target->user_id, [
                'email' => $target->email,
                'display_name' => 'Synthetic P104 Updated',
                'role_code' => 'STUDENT',
                'is_active' => 1,
                'student_number' => '',
                'reason' => 'Synthetic audit test',
            ])->assertRedirect(route('admin.users.show', $target->user_id));

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'ADMIN_USER_UPDATED',
            'actor_user_id' => $admin->user_id,
            'result' => 'SUCCESS',
        ]);

        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_ADMIN_MFA_RESET,
                'target_id' => (string) $target->user_id,
                'nonce' => 'synthetic-nonce',
                'user_id' => $admin->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($admin)->withSession($stepUpSession)
            ->withHeader('User-Agent', 'BAKAS-Test-Agent/4.0')
            ->post('/admin/users/'.$target->user_id.'/mfa-reset', ['reason' => 'Synthetic audit reset'])
            ->assertRedirect(route('admin.users.show', $target->user_id));

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'ADMIN_MFA_RESET',
            'actor_user_id' => $admin->user_id,
            'result' => 'SUCCESS',
        ]);
    }
}
