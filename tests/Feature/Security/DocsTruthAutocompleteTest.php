<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Docs-truth + autocomplete batch: current-state counts in README/SETUP/
 * HUMAN_TESTING/TRACEABILITY/DEPLOYMENT docs match the merged suite, the CI
 * badge sits at the top of the README, and every credential field carries the
 * correct autocomplete token (sign-in/current -> current-password,
 * new-password fields -> new-password, login identifier -> username,
 * email-only fields -> email, one-time codes -> one-time-code).
 * Presentation attributes only; no behaviour changes.
 */
class DocsTruthAutocompleteTest extends TestCase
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

    private function autocompleteFor(string $html, string $id): ?string
    {
        if (preg_match('/<input[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>/s', $html, $tag) !== 1) {
            return null;
        }

        return preg_match('/\bautocomplete="([^"]+)"/', $tag[0], $m) === 1 ? $m[1] : null;
    }

    public function test_login_and_current_password_fields_use_correct_tokens(): void
    {
        $login = $this->get('/login');
        $login->assertOk();
        $this->assertSame('username', $this->autocompleteFor($login->getContent(), 'email'));
        $this->assertSame('current-password', $this->autocompleteFor($login->getContent(), 'password'));

        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $content = $profile->getContent();
        $this->assertSame('current-password', $this->autocompleteFor($content, 'current_password'));
        $this->assertSame('current-password', $this->autocompleteFor($content, 'recovery_current_password'));
        $this->assertSame('current-password', $this->autocompleteFor($content, 'totp_current_password'));
        $this->post('/logout');

        $admin = $this->makeUser('ADMINISTRATOR');
        $target = $this->makeUser('STUDENT');
        $detail = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/'.$target->user_id);
        $detail->assertOk();
        $this->assertSame('current-password', $this->autocompleteFor($detail->getContent(), 'update_current_password'));
        $this->assertSame('email', $this->autocompleteFor($detail->getContent(), 'email'));
    }

    public function test_new_password_and_email_fields_use_correct_tokens(): void
    {
        $reset = $this->get('/password/reset?token=t&email=a@example.test');
        $reset->assertOk();
        $this->assertSame('email', $this->autocompleteFor($reset->getContent(), 'email'));
        $this->assertSame('new-password', $this->autocompleteFor($reset->getContent(), 'password'));
        $this->assertSame('new-password', $this->autocompleteFor($reset->getContent(), 'password_confirmation'));

        $forgot = $this->get('/password/email');
        $forgot->assertOk();
        $this->assertSame('email', $this->autocompleteFor($forgot->getContent(), 'email'));

        $firstLogin = $this->makeUser('INSTRUCTOR', [
            'email' => 'autocomplete.first@example.test',
            'password' => Hash::make('Temp-Pass-2026!'),
            'must_change_password' => true,
            'two_factor_confirmed_at' => null,
        ]);
        $this->post('/login', ['email' => $firstLogin->email, 'password' => 'Temp-Pass-2026!'])
            ->assertRedirect(route('security.first-login-password'));
        $firstLoginPage = $this->get('/security/first-login-password');
        $firstLoginPage->assertOk();
        $this->assertSame('new-password', $this->autocompleteFor($firstLoginPage->getContent(), 'password'));
        $this->assertSame('new-password', $this->autocompleteFor($firstLoginPage->getContent(), 'password_confirmation'));
        $this->post('/logout');

        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $this->assertSame('new-password', $this->autocompleteFor($profile->getContent(), 'new_password'));
        $this->assertSame('new-password', $this->autocompleteFor($profile->getContent(), 'password_confirmation'));
        // The TOTP confirm field only renders mid-enrollment; assert its token at source level.
        $profileSource = (string) file_get_contents(resource_path('views/profile/security.blade.php'));
        $this->assertStringContainsString('id="totp_code"', $profileSource);
        $this->assertStringContainsString('autocomplete="one-time-code"', $profileSource);
        $this->post('/logout');

        $admin = $this->makeUser('ADMINISTRATOR');
        $create = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/create');
        $create->assertOk();
        $this->assertSame('username', $this->autocompleteFor($create->getContent(), 'email'));
    }

    public function test_one_time_code_fields_use_one_time_code_token(): void
    {
        $staff = $this->makeUser('INSTRUCTOR', [
            'email' => 'autocomplete.otp@example.test',
            'password' => Hash::make('password'),
            'two_factor_confirmed_at' => now('UTC'),
        ]);
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor-challenge'));
        $challenge = $this->get('/two-factor-challenge');
        $challenge->assertOk();
        $this->assertSame('one-time-code', $this->autocompleteFor($challenge->getContent(), 'code'));
        $this->post('/logout');

        foreach ([
            'auth/first-factor-enrollment.blade.php' => 'autocomplete="one-time-code"',
            'changes/show.blade.php' => 'autocomplete="one-time-code"',
            'instructor/sections/submit.blade.php' => 'autocomplete="one-time-code"',
            'admin/users/show.blade.php' => 'autocomplete="one-time-code"',
        ] as $view => $needle) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString($needle, $source, $view);
        }
    }

    public function test_readme_badge_and_current_state_counts_are_truthful(): void
    {
        $readme = (string) file_get_contents(base_path('README.md'));
        $this->assertStringContainsString(
            '[![CI](https://github.com/polycurve/Bakas/actions/workflows/ci.yml/badge.svg)](https://github.com/polycurve/Bakas/actions/workflows/ci.yml)',
            $readme
        );
        $this->assertStringContainsString('462 tests / 7403 assertions', $readme);
        $this->assertStringContainsString('91.87%', $readme);
        $this->assertStringContainsString('(5934/6459, CI run 53323171958)', $readme);
        $this->assertStringNotContainsString('91.94%', $readme);
        $this->assertStringNotContainsString('351 tests / 5641 assertions', $readme);
        $this->assertStringNotContainsString('pending merge approval', $readme);

        foreach ([
            'docs/implementation/SETUP_GUIDE.md',
            'docs/implementation/HUMAN_TESTING_GUIDE.md',
        ] as $file) {
            $source = (string) file_get_contents(base_path($file));
            $this->assertStringContainsString('462 tests / 7403 assertions', $source, $file);
            $this->assertStringNotContainsString('304 tests / 4083 assertions', $source, $file);
        }

        $traceability = (string) file_get_contents(base_path('docs/implementation/REQUIREMENT_TRACEABILITY.md'));
        $nfrLine = '';
        foreach (explode("\n", $traceability) as $line) {
            if (str_contains($line, '| NFR-08 |')) {
                $nfrLine = $line;
                break;
            }
        }
        $this->assertNotSame('', $nfrLine);
        $this->assertStringContainsString('462 tests', $nfrLine);
        $this->assertStringNotContainsString('304 tests', $nfrLine);

        $deployment = (string) file_get_contents(base_path('docs/implementation/DEPLOYMENT_CHECKLIST.md'));
        $this->assertStringContainsString('462 tests / 7403 assertions', $deployment);
        $this->assertStringContainsString('32 migrations', $deployment);
        $this->assertStringNotContainsString('348 tests / 5601 assertions', $deployment);
    }
}
