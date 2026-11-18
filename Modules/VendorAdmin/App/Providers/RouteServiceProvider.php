<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'VendorAdmin';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\VendorAdmin\App\Http\Controllers';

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
     * Every vendor-portal route runs `ResolveVendorTenantMiddleware` (owned by
     * `Modules/Vendor`, built in `specs/030-vendor-audit`) after the API stack so
     * the active workspace is resolved, validated against an approved
     * `tenant_vendors` row, and merged into the request exactly once. This closes
     * the second half of Constitution Principle IV's NON-NEGOTIABLE dual-scoping
     * rule for the `vendor-api` surface: `vendor_id` (from the JWT) AND
     * `tenant_id` (from a validated, approved `X-Tenant-ID` header). Before this,
     * VendorAdmin's vendor-portal endpoints resolved only `vendor_id` — the same
     * gap already closed in `Modules/Vendor` by the same shared middleware
     * (`specs/031-vendor-admin-audit` REQ-031-001). Missing/invalid/non-approved
     * `X-Tenant-ID` → 404, never 403 (anti-enumeration).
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
