<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'ShippingProvider';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\ShippingProvider\App\Http\Controllers';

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
     * Six surfaces are mapped: admin/tenant/vendor/user (JWT) plus an
     * unauthenticated webhook surface and the web group. The webhook
     * surface is registered under `api/webhooks/...` with no auth
     * middleware — the carrier signature is its trust boundary.
     */
    public function map(): void
    {
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
        $this->mapApiRoutes();
        $this->mapWebhookRoutes();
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
     * Vendor API routes — dual-scoped via the shared ResolveVendorTenantMiddleware.
     *
     * The middleware reads X-Tenant-ID, validates an approved tenant_vendors row
     * for the authenticated vendor, and merges the resolved tenant_id into the
     * request. A missing, invalid, or non-approved header returns 404 before any
     * ShippingProvider controller runs (anti-enumeration). Reuses the same
     * middleware built in specs/030-vendor-audit and mounted by Brand, Product,
     * Pricing, Faqs, Settings, VendorAdmin, Vendor, and (after 047) Shipping.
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

    /**
     * Unauthenticated carrier webhook surface — prefix "api/webhooks",
     * served without a JWT guard. The carrier signature verified by the
     * resolved driver is the trust boundary.
     */
    protected function mapWebhookRoutes(): void
    {
        Route::prefix('api')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/webhook.php'));
    }
}
