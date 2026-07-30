<?php

declare(strict_types=1);

namespace Modules\Brand\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Brand';

    protected string $moduleNamespace = 'Modules\Brand\App\Http\Controllers';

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

    protected function mapAdminApiRoutes(): void
    {
        Route::prefix('api/admin')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/admin-api.php'));
    }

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
     * Brand controller runs (anti-enumeration — the client cannot distinguish
     * "no such tenant" from "not approved" or "brand not found").
     *
     * This reuses the same middleware built in specs/030-vendor-audit — it is
     * consumed, not reimplemented. VendorAdmin (031) and Settings (032) already
     * import and mount it the same way.
     */
    protected function mapVendorApiRoutes(): void
    {
        Route::prefix('api/vendor')
            ->middleware(['api', ResolveVendorTenantMiddleware::class])
            ->group(module_path($this->name, '/routes/vendor-api.php'));
    }

    protected function mapApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/user-api.php'));
    }
}
