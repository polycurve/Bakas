<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use DatabaseMigrations;

    private function totpCode(string $secret): string
    {
        $google2fa = app(Google2FA::class);
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp($secret, $step);
    }

    private function totpStep(): int
    {
        return (int) app(Google2FA::class)->getTimestamp();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, string>  $recoveryCodes
     * @return array{0: User, 1: string}
     */
    private function createTotpStaff(array $overrides = [], string $secret = 'JBSWY3DPEHPK3PXP', array $recoveryCodes = ['AAAA-BBBB', 'CCCC-DDDD']): array
    {
        $user = User::factory()->create(array_merge([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => false,
        ], $overrides));

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode($recoveryCodes)),
        ])->save();

        return [$user, $secret];
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in to BAKAS');
    }

    public function test_unauthenticated_dashboard_redirects_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_student_without_totp_is_authenticated_after_password_login(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.student@example.test',
        ]);

        $response = $this->post('/login', [
            'email' => $student->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($student);

        $this->get('/dashboard')->assertOk()->assertSee($student->display_name);

        $this->assertNotNull(User::find($student->user_id)->last_login_at_utc);
    }

    public function test_inactive_account_is_rejected_with_generic_error(): void
    {
        $inactive = User::factory()->inactive()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.inactive@example.test',
        ]);

        $response = $this->post('/login', [
            'email' => $inactive->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.wrong@example.test',
        ]);

        $response = $this->post('/login', [
            'email' => $student->email,
            'password' => 'not-the-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_with_totp_must_complete_challenge_before_authentication(): void
    {
        [$staff, $secret] = $this->createTotpStaff(['email' => 'syn.totp-staff@example.test']);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $this->assertGuest();

        $this->get('/two-factor-challenge')->assertOk();

        $this->post('/two-factor-challenge', ['code' => $this->totpCode($secret)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($staff);
    }

    public function test_totp_code_cannot_be_replayed(): void
    {
        [$staff, $secret] = $this->createTotpStaff(['email' => 'syn.replay@example.test']);
        $code = $this->totpCode($secret);
        $step = $this->totpStep();

        // Simulate the same time-step already having been consumed.
        DB::transaction(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$staff->user_id, $step]));

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_recovery_code_is_single_use(): void
    {
        [$staff] = $this->createTotpStaff(
            ['email' => 'syn.recovery-login@example.test'],
            'JBSWY3DPEHPK3PXP',
            ['AAAA-BBBB', 'CCCC-DDDD']
        );

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $this->post('/two-factor-challenge', ['recovery_code' => 'AAAA-BBBB'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($staff);

        $stored = Crypt::decryptString($staff->fresh()->getRawOriginal('two_factor_recovery_codes'));
        $this->assertSame(['CCCC-DDDD'], json_decode($stored, true));

        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $this->post('/two-factor-challenge', ['recovery_code' => 'AAAA-BBBB'])
            ->assertSessionHasErrors('recovery_code');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['recovery_code' => 'CCCC-DDDD'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_first_login_requires_password_change_and_fresh_login(): void
    {
        $staff = User::factory()->mustChangePassword()->create([
            'role_code' => 'INSTRUCTOR',
            'email' => 'syn.first-login@example.test',
        ]);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('security.first-login-password'));
        $this->assertGuest();

        $this->get('/security/first-login-password')->assertOk();

        $this->post('/security/first-login-password', [
            'password' => 'New-Strong-Password-1!',
            'password_confirmation' => 'New-Strong-Password-1!',
        ])->assertRedirect(route('login'));

        $this->assertGuest();

        $fresh = User::find($staff->user_id);
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('New-Strong-Password-1!', $fresh->password));

        $this->post('/login', ['email' => $staff->email, 'password' => 'New-Strong-Password-1!'])
            ->assertRedirect(route('security.first-factor-enrollment'));
        $this->assertGuest();
    }

    public function test_staff_without_totp_enrolls_totp_and_acknowledges_recovery_codes(): void
    {
        $staff = User::factory()->create([
            'role_code' => 'REGISTRAR',
            'must_change_password' => false,
            'email' => 'syn.enroll@example.test',
        ]);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('security.first-factor-enrollment'));
        $this->assertGuest();

        $this->get('/security/first-factor-enrollment')->assertOk();
        $secret = session('auth.enrollment.secret');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);

        $this->post('/security/first-factor-enrollment/confirm', ['code' => $this->totpCode($secret)])
            ->assertRedirect(route('security.first-factor-enrollment'));
        $this->assertGuest();

        $fresh = User::find($staff->user_id);
        $this->assertNotNull($fresh->two_factor_confirmed_at);
        $this->assertNotNull($fresh->two_factor_recovery_codes);

        $this->get('/security/first-factor-enrollment')->assertOk();

        $this->post('/security/first-factor-enrollment/acknowledge')
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_idle_timeout_logs_the_user_out(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)
            ->withSession([
                'auth.started_at' => time() - 60,
                'auth.last_activity_at' => time() - (31 * 60),
                'auth.session_epoch' => 0,
            ])
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_absolute_session_lifetime_logs_the_user_out_even_when_active(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);
        $student->forceFill(['role_code' => 'INSTRUCTOR'])->save();

        $this->actingAs($student)
            ->withSession([
                'auth.started_at' => time() - (481 * 60),
                'auth.last_activity_at' => time(),
                'auth.session_epoch' => 0,
            ])
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_valid_session_is_allowed_to_visit_dashboard(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)
            ->withSession([
                'auth.started_at' => time() - 60,
                'auth.last_activity_at' => time() - 10,
                'auth.session_epoch' => 0,
            ])
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_pending_state_expires_and_challenge_redirects_to_login(): void
    {
        $staff = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        $this->withSession([
            'auth.pending' => [
                'user_id' => $staff->user_id,
                'stage' => 'two_factor_challenge',
                'expires_at' => time() - 10,
            ],
        ])->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'email' => 'syn.throttle@example.test',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $student->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $student->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)
            ->withSession([
                'auth.started_at' => time() - 60,
                'auth.last_activity_at' => time() - 10,
                'auth.session_epoch' => 0,
            ])
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
