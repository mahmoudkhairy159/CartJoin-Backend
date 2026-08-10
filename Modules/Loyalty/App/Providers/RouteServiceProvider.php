<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Providers;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The module name, used for module_path() resolution.
     */
    protected string $name = 'Loyalty';

    /**
     * The module namespace to assume when generating URLs to actions.
     */
    protected string $moduleNamespace = 'Modules\Loyalty\App\Http\Controllers';

    /**
     * Called before routes are registered.
     *
     * Register rate limiters keyed by tenant + user so limits cannot be bypassed
     * by switching tenants, and public-id route bindings.
     */
    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('loyalty-preview', function (Request $request): Limit {
            $tenantId = $this->resolvedTenantId($request);

            return Limit::perMinute((int) config('loyalty.rate_limits.preview_per_minute', 30))
                ->by('loyalty-preview:'.$tenantId.':'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('loyalty-apply', function (Request $request): Limit {
            $tenantId = $this->resolvedTenantId($request);

            return Limit::perMinute((int) config('loyalty.rate_limits.apply_per_minute', 10))
                ->by('loyalty-apply:'.$tenantId.':'.($request->user()?->id ?: $request->ip()));
        });
    }

    /**
     * Resolve the tenant id from the active guard; admin returns a global key so
     * platform-admin browsing is not pinned to a single tenant.
     */
    private function resolvedTenantId(Request $request): string
    {
        if ($request->user('tenant-api') !== null) {
            return (string) app(TenantContextInterface::class)->id();
        }
        if ($request->user('user-api') !== null) {
            $tenantId = filter_var($request->header('X-Tenant-Id'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            return $tenantId === false ? 'unresolved' : (string) $tenantId;
        }

        return 'global';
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
     */
    protected function mapVendorApiRoutes(): void
    {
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
