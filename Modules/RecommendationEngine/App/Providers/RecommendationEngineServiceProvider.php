<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Providers;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Contracts\StockResolverInterface;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\RecommendationEngine\App\Models\RecommendationRanking;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class RecommendationEngineServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'RecommendationEngine';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'recommendationengine';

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
        foreach ([ProductRelation::class, RecommendationRanking::class] as $candidate) {
            $cache->observe($candidate, 'recommendations', static fn (Model $model): int => (int) $model->tenant_id);
        }
    }

    /**
     * Register the service provider.
     */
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
        $this->app->bind(RecommendationServiceInterface::class, RecommendationService::class);

        // Optional port — bound only when a sibling (e.g. Inventory) provides
        // an implementation. Mirrors OrderServiceProvider's optional-contract
        // pattern (research.md R7); when unbound, the stock leg of eligibility
        // is skipped silently (publishability still applies).
        try {
            $resolved = $this->app->make(StockResolverInterface::class);
            if ($resolved !== null) {
                $this->app->bind(StockResolverInterface::class, fn () => $resolved);
            }
        } catch (BindingResolutionException) {
            // No stock resolver available — gracefully degrade.
        }
    }

    /**
     * Register config. Delegates to the parent for normal module config,
     * then merges tenant ACL definitions into the global tenant-acl key.
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();

        $this->mergeConfigFrom(
            module_path($this->name, 'config/tenant_acl.php'),
            'tenant-acl'
        );
    }
}
