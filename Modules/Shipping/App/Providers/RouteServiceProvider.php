<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'Shipping';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Shipping\App\Http\Controllers';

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
     * Four API surfaces are mapped, mirroring the guards defined in
     * config/auth.php: admin-api, tenant-api, vendor-api, and user-api,
     * plus the web surface.
     */
    public function map(): void
    {
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
        $this->mapUserApiRoutes();
    }

    /**
     * Define the "web" routes for the application.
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
     * Vendor API routes — dual-scoped via the shared ResolveVendorTenantMiddleware.
     *
     * The middleware reads X-Tenant-ID, validates an approved tenant_vendors row
     * for the authenticated vendor, and merges the resolved tenant_id into the
     * request. A missing, invalid, or non-approved header returns 404 before any
     * Shipping controller runs (anti-enumeration — the client cannot distinguish
     * "no such tenant" from "not approved" or "shipment not found").
     *
     * This reuses the same middleware built in specs/030-vendor-audit — it is
     * consumed, not reimplemented. Brand, Product, Pricing, Faqs, Settings,
     * VendorAdmin, and Vendor all import and mount it the same way. Before this
     * audit, Shipping's Vendor surface resolved tenant_id from a nonexistent
     * VendorAdmin.tenant_id column (always 0), making every Vendor shipment
     * endpoint non-functional.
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
    protected function mapUserApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/user-api.php'));
    }
}
