<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Wallet route service provider (T043).
 *
 * Mounts only the guarded Admin/Tenant/User v1 APIs. The vendor surface is
 * intentionally NOT mounted — Wallet has no vendor capability per the spec.
 */
class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Wallet';

    protected string $moduleNamespace = 'Modules\Wallet\App\Http\Controllers';

    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapApiRoutes();
        // Vendor surface intentionally omitted — Wallet has no vendor capability.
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

    protected function mapApiRoutes(): void
    {
        Route::prefix('api/user')
            ->middleware('api')
            ->group(module_path($this->name, '/routes/user-api.php'));
    }
}
