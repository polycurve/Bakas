<?php

namespace Tests\Feature\Security;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CsrfProtectionTest extends TestCase
{
    public function test_high_risk_state_changing_routes_are_in_the_web_middleware_group(): void
    {
        $kernel = $this->app->make(Kernel::class);
        $webMiddleware = $kernel->getMiddlewareGroups()['web'] ?? [];
        $csrfClasses = [
            PreventRequestForgery::class,
            ValidateCsrfToken::class,
            VerifyCsrfToken::class,
        ];

        $this->assertTrue(
            array_intersect($csrfClasses, $webMiddleware) !== [],
            'The web middleware group must include Laravel CSRF protection.'
        );

        $routes = [
            ['POST', 'login'],
            ['POST', 'logout'],
            ['POST', 'changes/{changeRequest}/apply'],
            ['POST', 'registrar/slips/{slip}/revoke'],
            ['POST', 'admin/users/{user}/mfa-reset'],
            ['PATCH', 'admin/users/{user}'],
            ['POST', 'instructor/sections/{section}/submit'],
            ['PUT', 'instructor/grade-entries/{entry}'],
            ['PATCH', 'profile/security/password'],
            ['PATCH', 'concerns/{ticket}'],
        ];

        foreach ($routes as [$method, $uri]) {
            $matched = null;

            foreach (Route::getRoutes()->getRoutes() as $route) {
                if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                    $matched = $route;
                    break;
                }
            }

            $this->assertNotNull($matched, "Route {$method} {$uri} must exist.");
            $this->assertContains(
                'web',
                $matched->gatherMiddleware(),
                "Route {$method} {$uri} must be protected by the web/CSRF middleware group."
            );
        }
    }

    public function test_csrf_middleware_rejects_missing_and_mismatched_tokens_and_accepts_matching_tokens(): void
    {
        $middleware = new class($this->app, $this->app->make('encrypter')) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };

        $session = $this->app['session']->driver('array');
        $session->start();
        $session->put('_token', 'known-csrf-token-value');

        $makeRequest = function (array $parameters = [], array $headers = []) use ($session): Request {
            $request = Request::create('/login', 'POST', $parameters, [], [], [], '');
            $request->setLaravelSession($session);

            foreach ($headers as $name => $value) {
                $request->headers->set($name, $value);
            }

            return $request;
        };

        $passThrough = static fn () => response('next-called', 200);

        // Missing token is rejected.
        try {
            $middleware->handle($makeRequest(['email' => 'a@example.test', 'password' => 'secret']), $passThrough);
            $this->fail('Missing CSRF token should throw TokenMismatchException.');
        } catch (TokenMismatchException $e) {
            $this->assertSame('CSRF token mismatch.', $e->getMessage());
        }

        // Mismatched token is rejected.
        try {
            $middleware->handle($makeRequest(['_token' => 'wrong-token']), $passThrough);
            $this->fail('Mismatched CSRF token should throw TokenMismatchException.');
        } catch (TokenMismatchException $e) {
            $this->assertSame('CSRF token mismatch.', $e->getMessage());
        }

        // Matching _token field passes.
        $passed = $middleware->handle($makeRequest(['_token' => 'known-csrf-token-value']), $passThrough);
        $this->assertSame('next-called', $passed->getContent());

        // Matching X-CSRF-TOKEN header passes.
        $headerPassed = $middleware->handle(
            $makeRequest([], ['X-CSRF-TOKEN' => 'known-csrf-token-value']),
            $passThrough
        );
        $this->assertSame('next-called', $headerPassed->getContent());

        // Reading verbs do not require a token.
        $getRequest = Request::create('/login', 'GET');
        $getRequest->setLaravelSession($session);
        $readPassed = $middleware->handle($getRequest, $passThrough);
        $this->assertSame('next-called', $readPassed->getContent());
    }
}
