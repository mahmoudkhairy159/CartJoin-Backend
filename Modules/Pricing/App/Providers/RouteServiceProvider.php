<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'Pricing';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Pricing\App\Http\Controllers';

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
     *
     * ResolveVendorTenantMiddleware reads the X-Tenant-ID header, verifies an
     * `approved` tenant_vendors row exists for the authenticated vendor, and
     * merges the resolved tenant_id into the request. A missing, invalid, or
     * non-approved header returns 404 before any Pricing controller runs
     * (anti-enumeration — the client cannot distinguish "no such tenant" from
     * "not approved" or "no such price row").
     *
     * This reuses the same middleware built in specs/030-vendor-audit — it is
     * consumed, not reimplemented. VendorAdmin (031), Settings (032), Brand
     * (034) and Product (035) already import and mount it the same way, which
     * is why 036 does not add a Pricing-local copy of a NON-NEGOTIABLE check.
     */
    protected function mapVendorApiRoutes(): void
    {
        Route::prefix('api/vendor')
            ->middleware(['api', ResolveVendorTenantMiddleware::class])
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
