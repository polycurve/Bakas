<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Production Strengthening Batch S-1: /health readiness semantics, explicit
 * secure session cookie configuration, HTTPS-only HSTS, and nonce-based CSP
 * (script-src without unsafe-inline; style-src keeps it for inline style
 * attributes — documented remainder). Session revocation on password change
 * already exists via users.session_epoch + EnforceSessionPolicy (P0-10) and is
 * proven by SessionPolicyEpochTest (reset + profile flows), so it is not
 * duplicated here.
 */
class ProductionHardeningS1Test extends TestCase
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

    public function test_health_is_readiness_503_when_database_unavailable_and_up_stays_live(): void
    {
        $healthy = $this->getJson('/health');
        $healthy->assertOk();
        $healthy->assertJsonPath('status', 'ok');
        $healthy->assertJsonPath('database', 'ok');

        config(['database.default' => 'missing-connection-for-health-test']);
        try {
            $down = $this->getJson('/health');
            $down->assertStatus(503);
            $down->assertJsonPath('status', 'unavailable');
            $down->assertJsonPath('database', 'unavailable');

            // Framework liveness endpoint stays available independently of the DB.
            $this->get('/up')->assertOk();
        } finally {
            config(['database.default' => 'sqlsrv']);
        }

        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_session_cookie_is_secure_httponly_and_samesite_under_production_config(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $example);

        config([
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        $response = $this->get('/login');
        $response->assertOk();

        $sessionCookieName = (string) config('session.cookie');
        $cookie = '';
        foreach ($response->headers->all('set-cookie') as $setCookie) {
            foreach ((array) $setCookie as $candidate) {
                if (str_starts_with((string) $candidate, $sessionCookieName.'=')) {
                    $cookie = (string) $candidate;
                    break 2;
                }
            }
        }
        $this->assertNotSame('', $cookie, 'No '.$sessionCookieName.' session cookie was sent.');
        $lower = strtolower($cookie);
        $this->assertStringContainsString('secure', $lower);
        $this->assertStringContainsString('httponly', $lower);
        $this->assertStringContainsString('samesite=lax', $lower);
    }

    public function test_hsts_header_is_only_sent_over_https(): void
    {
        $plain = $this->get('/login');
        $plain->assertOk();
        $this->assertNull($plain->headers->get('Strict-Transport-Security'));

        $secure = $this->call('GET', 'https://bakas.test/login', [], [], [], ['HTTPS' => 'on', 'HTTP_HOST' => 'bakas.test']);
        $secure->assertOk();
        $hsts = (string) $secure->headers->get('Strict-Transport-Security');
        $this->assertStringContainsString('max-age=31536000', $hsts);
        $this->assertStringContainsString('includeSubDomains', $hsts);
    }

    public function test_csp_uses_nonce_for_scripts_without_unsafe_inline_and_blocks_framing(): void
    {
        $response = $this->get('/login');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/", $csp);
        $scriptDirective = '';
        foreach (explode(';', $csp) as $directive) {
            if (str_starts_with(trim($directive), 'script-src')) {
                $scriptDirective = trim($directive);
                break;
            }
        }
        $this->assertNotSame('', $scriptDirective);
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptDirective);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString('https://', $csp);
        $response->assertHeader('X-Frame-Options', 'DENY');

        // Every inline (src-less) script in every view carries the CSP nonce.
        $violations = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($iterator as $file) {
            if (! $file->isFile() || substr($file->getFilename(), -11) !== '.blade.php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>/', $source, $m) !== false) {
                foreach ($m[0] as $tag) {
                    if (! str_contains($tag, 'nonce=')) {
                        $violations[] = $file->getPathname().' :: '.$tag;
                    }
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function test_human_testing_guide_ci_statement_matches_current_truth(): void
    {
        $guide = (string) file_get_contents(base_path('docs/implementation/HUMAN_TESTING_GUIDE.md'));
        $this->assertStringNotContainsString('not yet executed on GitHub', $guide);
        $this->assertMatchesRegularExpression('/ci\\.yml.*GitHub\\s+Actions/s', $guide);
        $this->assertMatchesRegularExpression('/\\d+ tests \\/ \\d+ assertions/', $guide);
    }
}
