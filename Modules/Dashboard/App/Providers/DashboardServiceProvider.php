<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Providers;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Dashboard\App\Contracts\DashboardRepositoryInterface;
use Modules\Dashboard\App\Contracts\DashboardServiceInterface;
use Modules\Dashboard\App\Repositories\DashboardRepository;
use Modules\Dashboard\App\Services\DashboardService;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DashboardServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Dashboard';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'dashboard';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $cache = $this->app->make(ReferenceDataCache::class);
        foreach ([Order::class, OrderItem::class, Payment::class, Product::class, SupportTicket::class, InventoryBalance::class,
            TenantCustomer::class, User::class, Tenant::class, Vendor::class] as $model) {
            $cache->observe($model, 'dashboard-aggregates');
        }
        foreach ([Order::class, OrderItem::class, Payment::class, Product::class, SupportTicket::class,
            InventoryBalance::class, TenantCustomer::class] as $model) {
            $cache->observe($model, 'dashboard-aggregates', static fn (Model $row): int => (int) $row->tenant_id);
        }
    }

    public function register(): void
    {
        $this->app->bind(DashboardRepositoryInterface::class, DashboardRepository::class);
        parent::register();
        $this->app->bind(DashboardServiceInterface::class, DashboardService::class);
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
