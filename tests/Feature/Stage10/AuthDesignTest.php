<?php

namespace Tests\Feature\Stage10;

use Tests\TestCase;

/**
 * Design coverage for the public entry pages: branded landing page and the
 * sign-in page (identity mark, password visibility toggle, recovery link,
 * security help text) in the split-screen auth shell.
 */
class AuthDesignTest extends TestCase
{
    public function test_root_landing_page_is_branded_and_links_to_sign_in(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('BAKAS')
            ->assertSee('Tamper-evident grade management')
            ->assertSee('Grades you can verify. Changes you can trace.')
            ->assertSee('Sign in to BAKAS')
            ->assertSee('Sealed grade ledger')
            ->assertSee('Multi-person corrections')
            ->assertSee('Verifiable grade slips')
            ->assertSee('synthetic data only');
    }

    public function test_login_page_has_identity_mark_password_toggle_recovery_link_and_help_text(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in to BAKAS')
            ->assertSee('About BAKAS')
            ->assertSee('Tamper-evident grade management and verification')
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertSee('Forgot your password?')
            ->assertSee('Staff accounts require a one-time code')
            ->assertSee('Never share your password');
    }

    public function test_other_auth_pages_share_the_branded_auth_shell(): void
    {
        foreach (['/password/email', '/password/reset'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('About BAKAS')
                ->assertSee('Tamper-evident grade management and verification');
        }
    }
}
