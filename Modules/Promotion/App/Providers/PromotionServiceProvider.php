<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Providers;

use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\Contracts\PromotionRedemptionRepositoryInterface;
use Modules\Promotion\App\Contracts\PromotionRepositoryInterface;
use Modules\Promotion\App\Contracts\PromotionServiceInterface;
use Modules\Promotion\App\Repositories\PromotionRedemptionRepository;
use Modules\Promotion\App\Repositories\PromotionRepository;
use Modules\Promotion\App\Services\PromotionPriceResolver;
use Modules\Promotion\App\Services\PromotionService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PromotionServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Promotion';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'promotion';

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
     * Bind service contracts to their concrete implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(PromotionRedemptionRepositoryInterface::class, PromotionRedemptionRepository::class);
        $this->app->bind(PromotionRepositoryInterface::class, PromotionRepository::class);
        $this->app->bind(PromotionPriceResolverInterface::class, PromotionPriceResolver::class);
        $this->app->bind(PromotionServiceInterface::class, PromotionService::class);
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();

        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }
}
