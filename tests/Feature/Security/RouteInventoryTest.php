<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * P0-12: lock the public/auth route surface. Fortify and Passkeys package
 * routes are suppressed (AppServiceProvider::register) — this test fails
 * loudly if a package update (or accidental route registration) exposes a
 * package login, registration, or passwordless passkey-login route.
 *
 * The dev-only `_boost/browser-logs` route (laravel/boost, dev dependency)
 * is explicitly allowlisted; the framework `storage` and `up` routes too.
 */
class RouteInventoryTest extends TestCase
{
    /**
     * Exact expected public/auth route surface (method|method uri name).
     *
     * @var array<int, string>
     */
    private const EXPECTED_AUTH_ROUTES = [
        'DELETE profile/security/passkeys/{passkey} profile.security.passkeys.destroy',
        'DELETE profile/security/totp profile.security.totp.destroy',
        'GET|HEAD login login',
        'GET|HEAD password/email password.request',
        'GET|HEAD password/reset password.reset',
        'GET|HEAD profile/security profile.security',
        'GET|HEAD profile/security/passkeys profile.security.passkeys.index',
        'GET|HEAD security/first-factor-enrollment security.first-factor-enrollment',
        'GET|HEAD security/first-login-password security.first-login-password',
        'GET|HEAD two-factor-challenge two-factor-challenge',
        'PATCH profile/security/password profile.security.password.update',
        'POST login login.store',
        'POST logout logout',
        'POST password/email password.email',
        'POST password/reset password.update',
        'POST profile/security/passkeys profile.security.passkeys.store',
        'POST profile/security/passkeys/confirm profile.security.passkeys.confirm',
        'POST profile/security/passkeys/confirm/options profile.security.passkeys.confirm-options',
        'POST profile/security/passkeys/options profile.security.passkeys.options',
        'POST profile/security/recovery-codes/rotate profile.security.recovery-codes.rotate',
        'POST profile/security/totp/confirm profile.security.totp.confirm',
        'POST profile/security/totp/enrollment profile.security.totp.enrollment',
        'POST security/first-factor-enrollment/acknowledge security.first-factor-enrollment.acknowledge',
        'POST security/first-factor-enrollment/confirm security.first-factor-enrollment.confirm',
        'POST security/first-login-password security.first-login-password.update',
        'POST two-factor-challenge two-factor-challenge.store',
    ];

    /**
     * @return array<int, string>
     */
    private function authSurface(): array
    {
        $prefixes = ['login', 'logout', 'password', 'two-factor-challenge', 'security', 'profile/security'];

        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            $matches = false;
            foreach ($prefixes as $prefix) {
                if ($uri === $prefix || str_starts_with($uri, $prefix.'/')) {
                    $matches = true;
                    break;
                }
            }
            if (! $matches) {
                continue;
            }
            $routes[] = implode('|', $route->methods()).' '.$uri.' '.$route->getName();
        }

        sort($routes);

        return $routes;
    }

    public function test_auth_route_surface_matches_expected_inventory(): void
    {
        $expected = self::EXPECTED_AUTH_ROUTES;
        sort($expected);

        $this->assertSame($expected, $this->authSurface());
    }

    public function test_no_fortify_or_passkeys_package_routes_are_registered(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();

            $this->assertStringNotContainsString(
                'Laravel\\Fortify',
                $action,
                'Unexpected Fortify package route: '.$route->uri()
            );
            $this->assertStringNotContainsString(
                'Laravel\\Passkeys',
                $action,
                'Unexpected Passkeys package route: '.$route->uri()
            );
        }
    }

    public function test_no_registration_or_passwordless_passkey_login_route_exists(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = strtolower($route->uri());
            $name = strtolower((string) $route->getName());

            foreach (['register', 'signup', 'sign-up', 'passkeys/login', 'passkey-login', 'webauthn/login', 'magic-link'] as $needle) {
                $this->assertStringNotContainsString($needle, $uri, 'Unexpected public auth route URI: '.$route->uri());
                $this->assertStringNotContainsString($needle, $name, 'Unexpected public auth route name: '.$route->getName());
            }
        }
    }

    public function test_vendor_and_closure_routes_are_on_the_explicit_allowlist(): void
    {
        $allowedVendorUris = ['up', 'storage/{path}', '_boost/browser-logs'];
        // Framework closure routes: storage/{path} is Laravel's local-disk
        // file-serving route (GET|HEAD + PUT), rendered by the framework.
        $allowedClosureUris = ['/', 'health', 'logout', 'storage/{path}'];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();

            if (str_starts_with($action, 'App\\Http\\Controllers\\')) {
                continue;
            }

            if ($action === 'Closure') {
                $this->assertContains(
                    $route->uri(),
                    $allowedClosureUris,
                    'Unexpected closure route: '.$route->uri()
                );

                continue;
            }

            $this->assertContains(
                $route->uri(),
                $allowedVendorUris,
                'Unexpected vendor/package route: '.implode('|', $route->methods()).' '.$route->uri().' ('.$action.')'
            );
        }
    }
}
