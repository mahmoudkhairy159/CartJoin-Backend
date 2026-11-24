<?php

declare(strict_types=1);

namespace Modules\Settings\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'Settings';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Settings\App\Http\Controllers';

    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
        $this->mapApiRoutes();
    }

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
            ->group(function (): void {
                require module_path($this->name, '/routes/admin-api.php');
                require module_path($this->name, '/routes/release-operations.php');
            });
    }

    /**
     * Tenant admin API routes — prefix "api/tenant", served under the tenant-api guard.
     */
    protected function mapTenantApiRoutes(): void
    {
        Route::prefix('api/tenant')
            ->middleware('api')
            ->group(function (): void {
                require module_path($this->name, '/routes/tenant-api.php');
                require module_path($this->name, '/routes/early-access.php');
            });
    }

    /**
     * Vendor admin API routes — prefix "api/vendor", served under the vendor-api guard.
     *
     * The shared ResolveVendorTenantMiddleware (owned by Modules/Vendor, built
     * in 030-vendor-audit and reused by VendorAdmin in 031) runs on the whole
     * group, so the `X-Tenant-ID` workspace is validated as an APPROVED
     * tenant_vendors row — 404 otherwise — before any Settings controller
     * executes. Constitution Principle IV, NON-NEGOTIABLE dual-scoping;
     * reused rather than reimplemented (spec 032 research.md).
     */
    protected function mapVendorApiRoutes(): void
    {
        Route::prefix('api/vendor')
            ->middleware(['api', ResolveVendorTenantMiddleware::class])
            ->group(module_path($this->name, '/routes/vendor-api.php'));
    }

    /**
     * User API routes — prefix "api/user", resolved in the active storefront.
     */
    protected function mapApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/user-api.php'));
    }
}
