<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Must run before FortifyServiceProvider::boot() registers routes.
        // BAKAS defines its own authentication routes from the blueprint route
        // registry. Suppress package-owned Fortify/Passkeys routes so passwordless
        // passkey sign-in and generic package flows cannot bypass BAKAS policy.
        Fortify::ignoreRoutes();
        Passkeys::ignoreRoutes();
        Passkeys::useUserModel(User::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Paginator::defaultView('pagination.bakas');

        $trustedProxies = trim((string) config('bakas.trusted_proxies', ''));

        if ($trustedProxies !== '') {
            TrustProxies::at($trustedProxies === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))));
        }
    }
}
