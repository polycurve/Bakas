<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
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
        Paginator::defaultView('pagination.bakas');
    }
}
