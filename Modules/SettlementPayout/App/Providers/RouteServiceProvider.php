<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\SettlementPayout\App\Http\Controllers\AdyenSandboxPayoutWebhookController;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'SettlementPayout';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\SettlementPayout\App\Http\Controllers';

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
     * Three API surfaces are mapped: admin-api, tenant-api, vendor-api, plus
     * web. The User surface is intentionally NOT registered — SettlementPayout
     * exposes no Customer/User API (out of scope per spec.md).
     */
    public function map(): void
    {
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
        Route::post('api/webhooks/settlement-payout/adyen-sandbox', AdyenSandboxPayoutWebhookController::class)
            ->middleware('api')->name('settlement-payout.adyen-sandbox.webhook');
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
     * Vendor admin API routes — prefix "api/vendor", served under the vendor-api guard.
     *
     * ResolveVendorTenantMiddleware is mounted on the group so the active
     * tenant workspace (X-Tenant-ID) is resolved once and cached on the
     * request; vendor controllers read canonical TenantContext.
     */
    protected function mapVendorApiRoutes(): void
    {
        Route::prefix('api/vendor')
            ->middleware(['api', ResolveVendorTenantMiddleware::class])
            ->group(module_path($this->name, '/routes/vendor-api.php'));
    }
}
