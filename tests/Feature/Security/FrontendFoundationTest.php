<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class FrontendFoundationTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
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

    public function test_built_vite_assets_are_used_by_all_top_level_pages(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Run npm run build before the test suite.');

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);

        $css = 'build/'.$manifest['resources/css/app.css']['file'];
        $js = 'build/'.$manifest['resources/js/app.js']['file'];

        $landing = $this->get('/');
        $landing->assertOk();
        $landing->assertSee($css, false);
        $landing->assertSee($js, false);

        $login = $this->get('/login');
        $login->assertOk();
        $login->assertSee($css, false);
        $login->assertSee($js, false);

        $verify = $this->get('/slips/verify/'.str_repeat('a', 64));
        $verify->assertOk();
        $verify->assertSee($css, false);
        $verify->assertSee($js, false);

        $student = $this->makeUser('STUDENT');
        $dashboard = $this->actingAs($student)->withSession($this->activeSession())->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee($css, false);
        $dashboard->assertSee($js, false);
    }

    public function test_design_tokens_are_defined_once_and_dead_frontend_dependencies_are_removed(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertSame(1, substr_count($css, '--brand-900: #123B2A'));
        $this->assertStringNotContainsString("@import 'tailwindcss'", $css);

        foreach (['layouts/app.blade.php', 'layouts/auth.blade.php', 'welcome.blade.php', 'slips/verify.blade.php'] as $view) {
            $content = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString("@vite(['resources/css/app.css', 'resources/js/app.js'])", $content, $view);
            $this->assertStringNotContainsString('--brand-900', $content, $view);
            $this->assertStringNotContainsString('<style', $content, $view);
        }

        $vite = (string) file_get_contents(base_path('vite.config.js'));
        $this->assertStringNotContainsString('bunny', $vite);
        $this->assertStringNotContainsString('fonts:', $vite);

        $package = json_decode((string) file_get_contents(base_path('package.json')), true);
        $this->assertArrayNotHasKey('tailwindcss', $package['devDependencies'] ?? []);
        $this->assertArrayNotHasKey('@tailwindcss/vite', $package['devDependencies'] ?? []);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('data-confirm', $js);
        $this->assertStringContainsString('data-password-toggle', $js);
        $this->assertStringContainsString('data-passkey-resume', $js);
        // Scrollable regions must receive unique landmark labels (Task 5 axe
        // landmark-unique fix): seed <section aria-labelledby> names and
        // suffix inner table regions instead of reusing the section name.
        $this->assertStringContainsString('usedLabels', $js);
        $this->assertStringContainsString('section[aria-labelledby]', $js);
        $this->assertStringContainsString("' table'", $js);
    }

    public function test_pagination_markup_is_styled_and_accessible(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');

        for ($i = 0; $i < 21; $i++) {
            $this->makeUser('STUDENT');
        }

        $response = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');

        $response->assertOk();
        $response->assertSee('class="pagination"', false);
        $response->assertSee('class="pagination-link', false);
        $response->assertSeeText('Showing 1 to 20 of 22 results');
        $response->assertSeeText('Next');
        $response->assertSee('aria-current="page">1<', false);
        $response->assertSee('page=2', false);
        $response->assertDontSee('flex gap-2 items-center justify-between sm:hidden', false);
    }

    public function test_form_errors_expose_aria_invalid_and_aria_describedby(): void
    {
        $loginResponse = $this->followingRedirects()->from('/login')->post('/login', [
            'email' => 'synthetic@example.test',
            'password' => 'wrong-password',
        ]);

        $loginResponse->assertOk();
        $loginResponse->assertSee('id="form-errors"', false);
        $loginResponse->assertSee('aria-invalid="true"', false);
        $loginResponse->assertSee('aria-describedby="form-errors"', false);

        $loginContent = $loginResponse->getContent();
        $this->assertSame(1, substr_count($loginContent, 'aria-invalid="true"'));
        $this->assertMatchesRegularExpression(
            '~<input[^>]*name="email"[^>]*aria-invalid="true"[^>]*aria-describedby="form-errors"[^>]*>~',
            $loginContent
        );
        $this->assertDoesNotMatchRegularExpression(
            '~<input[^>]*name="password"[^>]*aria-invalid="true"~',
            $loginContent
        );

        $admin = $this->makeUser('ADMINISTRATOR');
        $target = $this->makeUser('STUDENT');

        $adminResponse = $this->actingAs($admin)->withSession($this->activeSession())
            ->followingRedirects()
            ->from('/admin/users/'.$target->user_id)
            ->patch('/admin/users/'.$target->user_id, [
                'email' => 'not-an-email',
                'display_name' => $target->display_name,
                'role_code' => 'STUDENT',
                'is_active' => 1,
            ]);

        $adminResponse->assertOk();
        $adminResponse->assertSee('id="form-errors"', false);

        $adminContent = $adminResponse->getContent();
        $this->assertMatchesRegularExpression(
            '~<input[^>]*name="email"[^>]*aria-invalid="true"[^>]*aria-describedby="form-errors"[^>]*>~',
            $adminContent
        );
        $this->assertDoesNotMatchRegularExpression(
            '~<input[^>]*name="display_name"[^>]*aria-invalid="true"~',
            $adminContent
        );
    }
}
