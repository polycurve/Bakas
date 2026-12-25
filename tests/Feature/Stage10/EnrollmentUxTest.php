<?php

namespace Tests\Feature\Stage10;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Enrollment UX: QR code option on the TOTP setup screen, globally visible
 * flash banners on the auth shell, and clear messaging when the pending
 * enrollment session expires.
 */
class EnrollmentUxTest extends TestCase
{
    use DatabaseMigrations;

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

    private function staffPendingEnrollment(): User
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

    public function test_enrollment_page_offers_qr_code_manual_key_copy_button_and_flash_banner(): void
    {
        $staff = $this->staffPendingEnrollment();

        $response = $this->get('/security/first-factor-enrollment');

        $response->assertOk()
            ->assertSee('Password verified. Set up two-factor authentication to continue.')
            ->assertSee('role="status"', false)
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('QR code to add BAKAS:'.$staff->email, false)
            ->assertSee('Manual setup key')
            ->assertSee('data-copy-secret', false)
            ->assertSee('otpauth://totp/', false);

        $secret = session('auth.enrollment.secret');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);
        $response->assertSee($secret);
    }

    public function test_standard_authenticator_code_confirms_enrollment_and_shows_success_banners(): void
    {
        $staff = $this->staffPendingEnrollment();
        $this->get('/security/first-factor-enrollment')->assertOk();

        $secret = (string) session('auth.enrollment.secret');
        $code = $this->rfc6238($secret, intdiv(time(), 30));

        $this->post('/security/first-factor-enrollment/confirm', ['code' => $code])
            ->assertRedirect(route('security.first-factor-enrollment'));

        $fresh = User::find($staff->user_id);
        $this->assertNotNull($fresh->two_factor_confirmed_at);

        $this->get('/security/first-factor-enrollment')
            ->assertOk()
            ->assertSee('Two-factor authentication is confirmed.')
            ->assertSee('Save your recovery codes');

        $this->post('/security/first-factor-enrollment/acknowledge')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'Two-factor authentication is active. Welcome to BAKAS.');
    }

    public function test_invalid_code_shows_error_banner_and_keeps_pending_enrollment(): void
    {
        $staff = $this->staffPendingEnrollment();
        $this->get('/security/first-factor-enrollment')->assertOk();

        $secret = (string) session('auth.enrollment.secret');
        $staleCode = $this->rfc6238($secret, intdiv(time(), 30) - 10);

        $this->followingRedirects()
            ->post('/security/first-factor-enrollment/confirm', ['code' => $staleCode])
            ->assertOk()
            ->assertSee('role="alert"', false)
            ->assertSee('The authentication code is invalid.')
            ->assertSee('Manual setup key')
            ->assertSee($secret);

        $this->assertNull(User::find($staff->user_id)->two_factor_confirmed_at);
    }

    public function test_expired_enrollment_session_redirects_to_login_with_clear_message(): void
    {
        $staff = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => null]);

        $this->withSession([
            'auth.pending' => [
                'user_id' => $staff->user_id,
                'stage' => 'first_factor_enrollment',
                'expires_at' => time() - 5,
            ],
        ])->get('/security/first-factor-enrollment')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your security setup session expired. Sign in again to continue.');
    }
}
