<?php

declare(strict_types=1);

namespace Modules\Order\App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Order';

    protected string $moduleNamespace = 'Modules\Order\App\Http\Controllers';

    public function boot(): void
    {
        parent::boot();
    }

    /**
     * No user (buyer) route group is mapped: 079-multi-vendor-checkout
     * removed the buyer's Order read/cancel surface (REQ-079-008), and
     * checkout itself has since moved to Modules/Invoice, which owns the
     * buyer's entire purchase surface. `routes/user-api.php` is deleted
     * rather than left empty so a stray route can't be re-added silently.
     */
    public function map(): void
    {
        $this->mapWebRoutes();
        $this->mapAdminApiRoutes();
        $this->mapTenantApiRoutes();
        $this->mapVendorApiRoutes();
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

    protected function mapVendorApiRoutes(): void
    {
        Route::prefix('api/vendor')
            ->middleware(['api', ResolveVendorTenantMiddleware::class])
            ->group(module_path($this->name, '/routes/vendor-api.php'));
    }
}
