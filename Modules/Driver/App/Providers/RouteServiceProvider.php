<?php

namespace Modules\Driver\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Driver';

    protected string $moduleNamespace = 'Modules\Driver\App\Http\Controllers';

    /**
     * Called before routes are registered.
     *
     * Register any model bindings or pattern based filters.
     */
    public function boot(): void
    {
        parent::boot();
    }

    /**
     * Define the routes for the application.
     */
    public function map(): void
    {
        $this->mapApiRoutes();

        $this->mapWebRoutes();

        $this->mapAdminApiRoutes();

        $this->mapDriverApiRoutes();
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     */
    protected function mapApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Api')
            ->group(module_path('Driver', '/routes/api.php'));
    }

    protected function mapAdminApiRoutes(): void
    {
        Route::prefix('api/admin')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Admin')
            ->group(module_path('Driver', '/routes/admin-api.php'));
    }

    protected function mapDriverApiRoutes(): void
    {
        Route::prefix('api/driver')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Driver')
            ->group(module_path('Driver', '/routes/driver-api.php'));
    }
}
