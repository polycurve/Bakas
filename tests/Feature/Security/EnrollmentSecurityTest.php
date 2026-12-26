<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P1-02: TOTP enrollment confirmation must be throttled, atomic, and
 * .env.example must enable session encryption by default.
 */
class EnrollmentSecurityTest extends TestCase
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

    /**
     * Current 30-second step, waiting briefly if a step boundary is imminent
     * so generated codes and the server verification land in the same step.
     */
    private function currentStep(): int
    {
        $remainder = time() % 30;
        if ($remainder >= 27) {
            sleep(30 - $remainder + 1);
        }

        return intdiv(time(), 30);
    }

    private function pendingStaff(): User
    {
        $staff = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => false,
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('security.first-factor-enrollment'));

        return $staff;
    }

    private function firstError(?string $key = 'code'): string
    {
        $errors = session('errors');

        return $errors ? (string) $errors->first($key) : '';
    }

    public function test_staff_enrollment_confirm_is_throttled_per_user_and_ip(): void
    {
        config(['bakas.auth.enrollment_confirm_attempts' => 3]);
        $staff = $this->pendingStaff();
        $this->get('/security/first-factor-enrollment')->assertOk();
        $secret = (string) session('auth.enrollment.secret');
        $staleCode = $this->rfc6238($secret, intdiv(time(), 30) - 10);

        for ($i = 0; $i < 3; $i++) {
            $this->post('/security/first-factor-enrollment/confirm', ['code' => $staleCode])
                ->assertSessionHasErrors('code');
        }

        $validCode = $this->rfc6238($secret, $this->currentStep());
        $this->post('/security/first-factor-enrollment/confirm', ['code' => $validCode])
            ->assertSessionHasErrors('code');

        $this->assertStringContainsString('Too many attempts', $this->firstError());

        $fresh = User::find($staff->user_id);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertNull($fresh->two_factor_secret);
    }

    public function test_enrollment_confirm_rolls_back_on_failure_and_retry_succeeds(): void
    {
        $staff = $this->pendingStaff();
        $this->get('/security/first-factor-enrollment')->assertOk();
        $secret = (string) session('auth.enrollment.secret');

        $step = $this->currentStep();
        $code = $this->rfc6238($secret, $step);

        // Fault injection: simulate a competing consumer that already used the
        // current TOTP step, so usp_ConsumeTotpStep fails after the secret was stored.
        DB::transaction(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$staff->user_id, $step]));

        $this->post('/security/first-factor-enrollment/confirm', ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertStringContainsString('could not be confirmed', $this->firstError());

        // The first write must have been rolled back: no stranded secret or confirmation.
        $afterFailure = User::find($staff->user_id);
        $this->assertNull($afterFailure->two_factor_secret);
        $this->assertNull($afterFailure->two_factor_confirmed_at);

        // Retry succeeds once the transient failure is gone (same pending secret, fresh step state).
        DB::table('users')->where('user_id', $staff->user_id)->update(['last_totp_step' => null]);
        $retryStep = $this->currentStep();
        $retryCode = $this->rfc6238($secret, $retryStep);

        $this->post('/security/first-factor-enrollment/confirm', ['code' => $retryCode])
            ->assertRedirect(route('security.first-factor-enrollment'));

        $confirmed = User::find($staff->user_id);
        $this->assertNotNull($confirmed->two_factor_confirmed_at);
        $this->assertNotNull($confirmed->two_factor_recovery_codes);
    }

    public function test_student_totp_confirm_is_throttled(): void
    {
        config(['bakas.auth.enrollment_confirm_attempts' => 2]);
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/enrollment')
            ->assertRedirect(route('profile.security'));

        $secret = (string) session('totp_enrollment_secret');
        $this->assertNotEmpty($secret);
        $staleCode = $this->rfc6238($secret, intdiv(time(), 30) - 10);

        for ($i = 0; $i < 2; $i++) {
            $this->actingAs($student)->withSession($this->activeSession())
                ->post('/profile/security/totp/confirm', ['code' => $staleCode])
                ->assertSessionHasErrors('code');
        }

        $validCode = $this->rfc6238($secret, $this->currentStep());
        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/profile/security/totp/confirm', ['code' => $validCode])
            ->assertSessionHasErrors('code');

        $this->assertStringContainsString('Too many attempts', $this->firstError());
        $this->assertNull(User::find($student->user_id)->two_factor_confirmed_at);
    }

    public function test_env_example_enables_session_encryption_by_default(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('SESSION_ENCRYPT=true', $example);
    }
}
