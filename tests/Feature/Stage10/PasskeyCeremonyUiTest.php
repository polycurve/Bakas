<?php

namespace Tests\Feature\Stage10;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class PasskeyCeremonyUiTest extends TestCase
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

    public function test_registrar_profile_security_offers_browser_passkey_registration_ceremony(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/profile/security')
            ->assertOk()
            ->assertSee('passkey-ceremony.js', false)
            ->assertSee('data-passkey-register', false)
            ->assertSee('data-options-url', false)
            ->assertSee('data-passkey-status', false)
            ->assertSee('navigator.credentials.create', false);
    }

    public function test_student_profile_security_has_no_passkey_ceremony_hooks(): void
    {
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($student)->withSession($this->activeSession())
            ->get('/profile/security')
            ->assertOk()
            ->assertDontSee('passkey-ceremony.js', false)
            ->assertDontSee('data-passkey-register', false);
    }

    public function test_registrar_pages_offer_action_bound_step_up_verification_button(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/changes/approved-for-application')
            ->assertOk()
            ->assertSee('data-passkey-step-up', false)
            ->assertSee('data-confirm-options-url', false)
            ->assertSee('passkey-ceremony.js', false);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/slips')
            ->assertOk()
            ->assertSee('Verify passkey')
            ->assertSee('data-passkey-step-up', false);
    }

    public function test_admin_user_page_offers_step_up_verification_for_mfa_reset(): void
    {
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);
        $target = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($admin)->withSession($this->activeSession())
            ->get('/admin/users/'.$target->user_id)
            ->assertOk()
            ->assertSee('data-passkey-step-up', false)
            ->assertSee('passkey-ceremony.js', false);
    }

    public function test_ceremony_script_implements_webauthn_and_secure_context_guard(): void
    {
        $path = public_path('js/passkey-ceremony.js');

        $this->assertFileExists($path);

        $source = (string) file_get_contents($path);

        $this->assertStringContainsString('navigator.credentials.create', $source);
        $this->assertStringContainsString('navigator.credentials.get', $source);
        $this->assertStringContainsString('isSecureContext', $source);
        $this->assertStringContainsString('base64UrlToBuffer', $source);
        $this->assertStringContainsString('passkeys/confirm/options', $source);
    }
}
