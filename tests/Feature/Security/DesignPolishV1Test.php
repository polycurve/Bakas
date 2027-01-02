<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Design Polish V — Batch V-1: shared in-field password visibility component
 * and the loading/assurance system (progress bar, button loading labels,
 * page-transition overlay, skeletons, search announcing, toast icons).
 *
 * Presentation/interaction only: routes, schema, procedures, auth, scope,
 * masking and audit behaviour are untouched.
 */
class DesignPolishV1Test extends TestCase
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

    public function test_shared_password_field_component_renders_one_in_field_eye_toggle(): void
    {
        $componentPath = resource_path('views/components/password-field.blade.php');
        $this->assertFileExists($componentPath);
        $component = (string) file_get_contents($componentPath);
        $this->assertStringContainsString('<x-icon name="eye"', $component);
        $this->assertStringContainsString('<x-icon name="eye-off"', $component);

        $html = Blade::render('<x-password-field id="password" name="password" autocomplete="current-password" required />');

        foreach ([
            'class="password-field"',
            'type="password"',
            'id="password"',
            'name="password"',
            'autocomplete="current-password"',
            'data-password-toggle',
            'class="password-toggle"',
            'type="button"',
            'aria-controls="password"',
            'aria-pressed="false"',
            'aria-label="Show password"',
            'password-toggle-icon--show',
            'password-toggle-icon--hide',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }

        // Single icon-only button inside the field; no separate text "Show" button.
        $this->assertSame(1, substr_count($html, 'data-password-toggle'));
        $this->assertStringNotContainsString('toggle-button', $html);
        $this->assertStringNotContainsString('>Show<', $html);
        $this->assertStringNotContainsString('>Hide<', $html);
    }

    public function test_shared_password_field_supports_strength_meter_and_error_state(): void
    {
        $html = Blade::render('<x-password-field id="new_password" name="password" autocomplete="new-password" minlength="15" required :strength="true" />');

        $this->assertStringContainsString('data-password-strength-input', $html);
        $this->assertStringContainsString('data-password-strength', $html);
        $this->assertStringContainsString('data-for="new_password"', $html);
        $this->assertStringContainsString('aria-controls="new_password"', $html);
        $this->assertStringContainsString('minlength="15"', $html);
    }

    public function test_every_password_input_in_views_uses_the_shared_component(): void
    {
        $views = File::allFiles(resource_path('views'));
        $componentRel = 'components/password-field.blade.php';

        foreach ($views as $file) {
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            if ($rel === $componentRel) {
                continue;
            }
            $this->assertStringNotContainsString(
                'type="password"',
                $file->getContents(),
                $rel.' must render password fields through <x-password-field>.'
            );
        }

        foreach ([
            'auth/login.blade.php',
            'auth/reset-password.blade.php',
            'auth/first-login-password.blade.php',
            'profile/security.blade.php',
            'admin/users/show.blade.php',
        ] as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('<x-password-field', $source, $view.' must use <x-password-field>.');
        }
    }

    public function test_password_screens_render_the_icon_toggle_and_keep_existing_hooks(): void
    {
        $login = $this->get('/login');
        $login->assertOk();
        $login->assertSee('class="password-field"', false);
        $login->assertSee('class="password-toggle"', false);
        $login->assertSee('data-password-toggle', false);
        $login->assertSee('aria-controls="password"', false);
        $login->assertSee('aria-pressed="false"', false);
        $login->assertSee('aria-label="Show password"', false);
        $login->assertSee('password-toggle-icon--show', false);
        $login->assertSee('password-toggle-icon--hide', false);
        $login->assertDontSee('toggle-button', false);
        $login->assertDontSee('>Show<', false);
        $this->assertSame(1, substr_count($login->getContent(), 'data-password-toggle'));

        $reset = $this->get('/password/reset?token=synthetic-token&email=student@example.test');
        $reset->assertOk();
        $reset->assertSee('data-password-strength', false);
        $reset->assertSee('data-password-strength-input', false);
        $this->assertSame(2, substr_count($reset->getContent(), 'data-password-toggle'));
        $this->assertStringContainsString('aria-controls="password"', $reset->getContent());
        $this->assertStringContainsString('aria-controls="password_confirmation"', $reset->getContent());
        $reset->assertDontSee('toggle-button', false);

        // First-login password gate keeps one toggle per field.
        $firstLoginUser = $this->makeUser('INSTRUCTOR', [
            'email' => 'first.login@example.test',
            'password' => Hash::make('Temp-Pass-2026!'),
            'must_change_password' => true,
            'two_factor_confirmed_at' => null,
        ]);
        $this->post('/login', ['email' => $firstLoginUser->email, 'password' => 'Temp-Pass-2026!'])
            ->assertRedirect(route('security.first-login-password'));
        $firstLogin = $this->get('/security/first-login-password');
        $firstLogin->assertOk();
        $this->assertSame(2, substr_count($firstLogin->getContent(), 'data-password-toggle'));
        $this->assertStringContainsString('aria-controls="password"', $firstLogin->getContent());
        $this->assertStringContainsString('aria-controls="password_confirmation"', $firstLogin->getContent());
        $this->post('/logout');

        // Account security: all five password inputs (change password x3 + recovery + TOTP).
        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $this->assertSame(5, substr_count($profile->getContent(), 'data-password-toggle'));
        foreach (['current_password', 'new_password', 'password_confirmation', 'recovery_current_password', 'totp_current_password'] as $id) {
            $this->assertStringContainsString('aria-controls="'.$id.'"', $profile->getContent(), $id);
        }
        $profile->assertSee('data-password-strength', false);
        $this->assertSame(1, substr_count($profile->getContent(), 'data-password-strength-input'));
        $this->post('/logout');

        // Admin user detail: sensitive update current-password field.
        $admin = $this->makeUser('ADMINISTRATOR');
        $target = $this->makeUser('STUDENT');
        $detail = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/'.$target->user_id);
        $detail->assertOk();
        $this->assertStringContainsString('aria-controls="update_current_password"', $detail->getContent());
        $this->assertSame(1, substr_count($detail->getContent(), 'data-password-toggle'));
    }

    public function test_password_toggle_js_swaps_icons_and_aria_state_without_text_labels(): void
    {
        $js = (string) file_get_contents(resource_path('js/app.js'));

        foreach ([
            'data-password-toggle',
            'aria-pressed',
            "'Show password'",
            "'Hide password'",
            'input.type',
            'input.focus()',
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $this->assertStringNotContainsString("textContent = show ? 'Hide' : 'Show'", $js);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.password-field .password-toggle',
            '.password-field input',
            'padding-right: 52px',
            'width: 44px',
            'height: 44px',
            '.password-toggle[aria-pressed="true"]',
            '.password-toggle-icon--hide',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_loading_assurance_markup_is_rendered_on_app_and_auth_layouts(): void
    {
        $auth = $this->get('/login');
        $auth->assertOk();

        $student = $this->makeUser('STUDENT');
        $app = $this->actingAs($student)->withSession($this->activeSession())->get('/dashboard');
        $app->assertOk();

        foreach ([$auth, $app] as $response) {
            $content = $response->getContent();
            foreach ([
                'data-top-progress',
                'role="progressbar"',
                'data-page-loading-overlay',
                'data-page-loading-message',
                'data-toast-templates',
            ] as $hook) {
                $this->assertStringContainsString($hook, $content, $hook);
            }
            $this->assertStringContainsString('aria-hidden="true" hidden', $content);
        }
    }

    public function test_loading_assurance_js_and_css_implement_progress_overlay_skeletons_and_guard(): void
    {
        $js = (string) file_get_contents(resource_path('js/app.js'));

        foreach ([
            'data-top-progress',
            'data-page-loading-overlay',
            'data-page-loading-message',
            'data-loading-label',
            'data-loading-message',
            'data-loading-download',
            'data-no-loading',
            '600',
            '250',
            'aria-busy',
            'data-loading',
            'submitter',
            'pageshow',
            'btn-spinner',
            'skeleton-stack--stats',
            'skeleton-card',
            'skeleton-row',
            'skeleton-notification',
            'stat-grid',
            'notifications-list',
            'BakasToast',
            'data-toast-template',
            'data-toast-type',
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        // Honest loading: indeterminate indicators only (no numeric percent width in the loading code).
        $this->assertStringNotContainsString('aria-valuenow', $js);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.top-progress',
            '.top-progress-bar',
            '.page-loading-overlay',
            '.page-loading-card',
            '.btn-spinner',
            '.spinner',
            '.skeleton-card',
            '.skeleton-row',
            '.skeleton-notification',
            '.toast--error',
            'prefers-reduced-motion: reduce',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_button_loading_labels_are_present_tense_for_the_primary_actions(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('data-loading-label="Signing in…"', false);

        $this->get('/password/email')
            ->assertOk()
            ->assertSee('data-loading-label="Sending reset link…"', false);

        $this->get('/password/reset?token=t&email=a@example.test')
            ->assertOk()
            ->assertSee('data-loading-label="Resetting password…"', false);

        $student = $this->makeUser('STUDENT');
        $dashboard = $this->actingAs($student)->withSession($this->activeSession())->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee('data-loading-label="Searching…"', false);
        $this->post('/logout');

        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $profile->assertSee('data-loading-label="Updating password…"', false);
        $this->post('/logout');

        $admin = $this->makeUser('ADMINISTRATOR');
        $users = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $users->assertOk();
        $users->assertSee('data-loading-label="Searching…"', false);

        $expectations = [
            'instructor/sections/gradebook.blade.php' => ['data-loading-label="Saving draft…"'],
            'instructor/sections/partials/correction-modal.blade.php' => ['data-loading-label="Submitting request…"'],
            'instructor/sections/submit.blade.php' => ['data-loading-label="Submitting grade sheet…"'],
            'registrar/slips/index.blade.php' => ['data-loading-label="Issuing slip…"', 'data-loading-label="Revoking slip…"'],
            'changes/registrar-approved.blade.php' => ['data-loading-label="Applying correction…"'],
            'changes/show.blade.php' => ['data-loading-label="Recording decision…"', 'data-loading-label="Scanning evidence…"', 'data-loading-label="Recording override…"'],
            'auth/two-factor-challenge.blade.php' => ['data-loading-label="Verifying code…"'],
            'layouts/app.blade.php' => ['data-loading-label="Signing out…"'],
        ];

        foreach ($expectations as $view => $needles) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $source, $view.' -> '.$needle);
            }
        }
    }

    public function test_search_shows_searching_state_and_announces_result_count(): void
    {
        $student = $this->makeUser('STUDENT');

        $page = $this->actingAs($student)->withSession($this->activeSession())->get('/dashboard?q=zzzz-no-such-record');
        $page->assertOk();
        $page->assertSee('data-loading-label="Searching…"', false);
        $page->assertSee('data-search-result-count', false);
        $page->assertSee('role="status"', false);
        $page->assertSee('aria-live="polite"', false);
        $page->assertSeeText('0 results found');
        $page->assertSeeText('No matching sections, subjects, or students in your scope.');
    }

    public function test_gradebook_autosave_and_toast_wording_align_with_the_loading_system(): void
    {
        $gradebook = (string) file_get_contents(resource_path('js/gradebook.js'));
        foreach ([
            'Saving…',
            'Saved ',
            "Couldn't save. Please retry",
            'saveDraft',
        ] as $hook) {
            $this->assertStringContainsString($hook, $gradebook, $hook);
        }

        $app = (string) file_get_contents(resource_path('js/app.js'));
        foreach ([
            'data-toast-templates',
            'toast--error',
            "type === 'error'",
            'data-toast-text',
        ] as $hook) {
            $this->assertStringContainsString($hook, $app, $hook);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.toast--error', $css);
    }
}
