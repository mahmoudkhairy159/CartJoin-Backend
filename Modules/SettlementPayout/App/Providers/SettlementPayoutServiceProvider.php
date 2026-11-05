<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Providers;

use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\Repositories\PayoutEventRepository;
use Modules\SettlementPayout\App\Repositories\PayoutRepository;
use Modules\SettlementPayout\App\Repositories\SettlementLineRepository;
use Modules\SettlementPayout\App\Repositories\SettlementRepository;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Services\SettlementGenerationService;
use Modules\SettlementPayout\App\Services\SettlementPayoutService;
use Modules\SettlementPayout\App\Services\SettlementPeriodResolver;
use Modules\SettlementPayout\App\Services\SettlementSettingService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SettlementPayoutServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'SettlementPayout';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'settlementpayout';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->registerServices();
    }

    /**
     * Bind repository implementations and the public
     * service contracts that sibling/admin/tenant/vendor surfaces consume.
     */
    protected function registerServices(): void
    {
        $this->app->bind(SettlementRepositoryInterface::class, SettlementRepository::class);
        $this->app->bind(SettlementLineRepositoryInterface::class, SettlementLineRepository::class);

        // Internal repositories — bound so the container can inject them.
        $this->app->bind(TenantVendorSettlementSettingRepository::class);
        $this->app->bind(SettlementRepository::class);
        $this->app->bind(SettlementLineRepository::class);
        $this->app->bind(PayoutRepository::class);
        $this->app->bind(PayoutEventRepository::class);

        // Internal support.
        $this->app->bind(SettlementPeriodResolver::class);

        // Façades — the contracts other modules and surfaces bind against.
        $this->app->bind(SettlementSettingServiceInterface::class, SettlementSettingService::class);
        $this->app->bind(SettlementGenerationServiceInterface::class, SettlementGenerationService::class);
        $this->app->bind(SettlementPayoutServiceInterface::class, SettlementPayoutService::class);
    }

    /**
     * Delegates to the parent for normal module config, then merges
     * SettlementPayout-owned ACL definitions into the global acl/tenant-acl/
     * vendor-acl keys (admin, tenant, vendor surfaces respectively).
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();

        $this->mergeConfigFrom(
            module_path($this->name, 'config/acl.php'),
            'acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/tenant_acl.php'),
            'tenant-acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/vendor_acl.php'),
            'vendor-acl'
        );
    }
}
