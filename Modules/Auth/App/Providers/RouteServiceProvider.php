<?php

declare(strict_types=1);

namespace Modules\Auth\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'Auth';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Auth\App\Http\Controllers';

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
     *
     * Five API surfaces are mapped, mirroring the guards defined in config/auth.php:
     * admin-api, tenant-api, vendor-api, and the user (api) surface, plus web.
     */
    public function map(): void
    {
        Route::prefix('api/platform/v1/customer')->middleware('api')
            ->name('platform-api.customer.')->group(module_path($this->name, '/routes/platform-api.php'));
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
        $this->mapApiRoutes();
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')
            ->group(module_path($this->name, '/routes/web.php'));
    }

    /**
     * Admin API routes — prefix "api/admin", served under the admin-api guard.
     */
    protected function mapAdminApiRoutes(): void
    {
        Route::prefix('api/admin')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/admin-api.php'));
    }

    /**
     * Tenant admin API routes — prefix "api/tenant", served under the tenant-api guard.
     */
    protected function mapTenantApiRoutes(): void
    {
        Route::prefix('api/tenant')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/tenant-api.php'));
    }

    /**
     * Vendor admin API routes — prefix "api/vendor", served under the vendor-api guard.
     */
    protected function mapVendorApiRoutes(): void
    {
        // Intentionally unscoped: authentication must complete before workspace selection.
        Route::prefix('api/vendor')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/vendor-api.php'));
    }

    /**
     * User API routes — prefix "api/user", served under the user-api guard.
     */
    protected function mapApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/user-api.php'));
    }
}
