<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\RecoveryCodeMatcher;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $defaults = ['role_code' => $role];

        if ($role !== 'STUDENT' && ! array_key_exists('two_factor_confirmed_at', $attributes)) {
            $defaults['two_factor_confirmed_at'] = now('UTC');
        }

        return User::factory()->create(array_merge($defaults, $attributes));
    }

    public function test_security_headers_are_present_on_public_authenticated_health_and_verify_responses(): void
    {
        $assertHeaders = function ($response, string $expectedReferrer): void {
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'DENY');
            $response->assertHeader('Referrer-Policy', $expectedReferrer);
            $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        };

        $assertHeaders($this->get('/'), 'strict-origin-when-cross-origin');
        $assertHeaders($this->get('/login'), 'strict-origin-when-cross-origin');
        $assertHeaders($this->get('/health'), 'strict-origin-when-cross-origin');

        $student = $this->makeUser('STUDENT');
        $dashboard = $this->actingAs($student)->withSession($this->activeSession())->get('/dashboard');
        $dashboard->assertOk();
        $assertHeaders($dashboard, 'strict-origin-when-cross-origin');

        // Public slip verification keeps its stricter no-referrer policy and no-store cache.
        $verify = $this->get('/slips/verify/'.str_repeat('a', 64));
        $verify->assertOk();
        $assertHeaders($verify, 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $verify->headers->get('Cache-Control'));
    }

    public function test_key_rotation_and_trusted_proxies_configuration_is_present(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('LEDGER_HMAC_KEY_V2=', $env);
        $this->assertStringContainsString('SLIP_SIGNING_KEY_V2=', $env);
        $this->assertStringContainsString('TRUSTED_PROXIES=', $env);

        $config = (string) file_get_contents(config_path('bakas.php'));
        $this->assertStringContainsString("'v2' => env('LEDGER_HMAC_KEY_V2')", $config);
        $this->assertStringContainsString("'v2' => env('SLIP_SIGNING_KEY_V2')", $config);
        $this->assertStringContainsString("'trusted_proxies'", $config);

        $bootstrap = (string) file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString('SecurityHeaders::class', $bootstrap);

        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('TrustProxies::at', $provider);
        $this->assertStringContainsString("config('bakas.trusted_proxies'", $provider);
    }

    public function test_admin_search_escapes_sql_like_wildcards(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR', ['display_name' => 'Admin Account']);
        $this->makeUser('STUDENT', ['email' => 'normal@example.test', 'display_name' => 'Normal User']);
        $this->makeUser('STUDENT', ['email' => 'percent@example.test', 'display_name' => 'Percent % User']);
        $this->makeUser('STUDENT', ['email' => 'under@example.test', 'display_name' => 'Under_score User']);
        $this->makeUser('STUDENT', ['email' => 'bracket@example.test', 'display_name' => 'Bracket [User]']);

        $search = function (string $q) use ($admin) {
            return $this->actingAs($admin)->withSession($this->activeSession())
                ->get('/admin/users?'.http_build_query(['q' => $q]));
        };

        $percent = $search('%');
        $percent->assertOk();
        $percent->assertSeeText('percent@example.test');
        $percent->assertDontSeeText('normal@example.test');
        $percent->assertDontSeeText('under@example.test');
        $percent->assertDontSeeText('bracket@example.test');

        $underscore = $search('_');
        $underscore->assertOk();
        $underscore->assertSeeText('under@example.test');
        $underscore->assertDontSeeText('normal@example.test');
        $underscore->assertDontSeeText('percent@example.test');

        $bracket = $search('[');
        $bracket->assertOk();
        $bracket->assertSeeText('bracket@example.test');
        $bracket->assertDontSeeText('normal@example.test');

        // A literal wildcard sequence that matches nothing must not behave as "match everything".
        $none = $search('%_%');
        $none->assertOk();
        $none->assertSeeText('No accounts found.');
        $none->assertDontSeeText('normal@example.test');
    }

    public function test_recovery_code_matching_is_case_insensitive_and_uses_constant_time_comparison(): void
    {
        $codes = ['AAAA-BBBB', 'CCCC-DDDD', 'EEEE-FFFF'];

        $this->assertSame(0, RecoveryCodeMatcher::matchIndex($codes, 'aaaa-bbbb'));
        $this->assertSame(1, RecoveryCodeMatcher::matchIndex($codes, 'cccc-dddd'));
        $this->assertSame(2, RecoveryCodeMatcher::matchIndex($codes, '  EEEE-FFFF  '));
        $this->assertNull(RecoveryCodeMatcher::matchIndex($codes, 'GGGG-HHHH'));
        $this->assertNull(RecoveryCodeMatcher::matchIndex($codes, 'AAAA-BBBB-EXTRA'));
        $this->assertNull(RecoveryCodeMatcher::matchIndex([], 'AAAA-BBBB'));

        $matcherSource = (string) file_get_contents(app_path('Support/Auth/RecoveryCodeMatcher.php'));
        $this->assertStringContainsString('hash_equals', $matcherSource);

        $controllerSource = (string) file_get_contents(app_path('Http/Controllers/Auth/TwoFactorChallengeController.php'));
        $this->assertStringContainsString('RecoveryCodeMatcher::matchIndex', $controllerSource);
        $this->assertStringNotContainsString('=== $normalized', $controllerSource);
    }

    public function test_recovery_code_at_last_position_verifies_through_the_two_factor_challenge(): void
    {
        $codes = ['AAAA-BBBB', 'CCCC-DDDD', 'EEEE-FFFF'];
        $staff = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => false,
            'password' => Hash::make('password'),
        ]);
        $staff->forceFill([
            'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode($codes)),
        ])->save();

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));

        $this->post('/two-factor-challenge', ['recovery_code' => 'eeee-ffff'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($staff);

        $remaining = json_decode(Crypt::decryptString((string) $staff->fresh()->getRawOriginal('two_factor_recovery_codes')), true);
        $this->assertSame(['AAAA-BBBB', 'CCCC-DDDD'], array_values($remaining));
    }
}
