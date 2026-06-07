<?php

namespace Modules\Vehicle\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Vehicle\App\Http\Controllers';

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
        $this->mapTenantApiRoutes();
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')
            ->namespace($this->moduleNamespace)
            ->group(module_path('Vehicle', '/routes/web.php'));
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
            ->group(module_path('Vehicle', '/routes/api.php'));
    }

    protected function mapAdminApiRoutes(): void
    {
        Route::prefix('api/admin')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Admin')
            ->group(module_path('Vehicle', '/routes/admin-api.php'));
    }

    protected function mapDriverApiRoutes(): void
    {
        Route::prefix('api/driver')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Driver')
            ->group(module_path('Vehicle', '/routes/driver-api.php'));
    }

    protected function mapTenantApiRoutes(): void
    {
        Route::prefix('api/tenant')
            ->middleware('api')
            ->namespace($this->moduleNamespace.'\Tenant')
            ->group(module_path('Vehicle', '/routes/tenant-api.php'));
    }
}
