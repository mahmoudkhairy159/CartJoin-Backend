<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\RecommendationEngine\App\Contracts\ProductRelationRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationCatalogRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationExclusionRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationRankingRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Jobs\BestsellersJob;
use Modules\RecommendationEngine\App\Jobs\FrequentlyBoughtTogetherJob;
use Modules\RecommendationEngine\App\Jobs\PruneRecommendationMetricReceipts;
use Modules\RecommendationEngine\App\Jobs\RelatedProductsJob;
use Modules\RecommendationEngine\App\Jobs\TrendingJob;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\RecommendationEngine\App\Models\RecommendationRanking;
use Modules\RecommendationEngine\App\Repositories\ProductRelationRepository;
use Modules\RecommendationEngine\App\Repositories\RecommendationCatalogRepository;
use Modules\RecommendationEngine\App\Repositories\RecommendationExclusionRepository;
use Modules\RecommendationEngine\App\Repositories\RecommendationRankingRepository;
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

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new FanOutTenantsJob(TrendingJob::class))->name('recommendations.trending')->hourlyAt(20)->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(RelatedProductsJob::class))->name('recommendations.related')->dailyAt('02:20')->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(FrequentlyBoughtTogetherJob::class))->name('recommendations.bought-together')->dailyAt('02:30')->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(BestsellersJob::class))->name('recommendations.bestsellers')->dailyAt('02:40')->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(PruneRecommendationMetricReceipts::class))->name('recommendations.receipts')->dailyAt('03:20')->withoutOverlapping();
        });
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
        $this->app->bind(ProductRelationRepositoryInterface::class, ProductRelationRepository::class);
        $this->app->bind(RecommendationCatalogRepositoryInterface::class, RecommendationCatalogRepository::class);
        $this->app->bind(RecommendationExclusionRepositoryInterface::class, RecommendationExclusionRepository::class);
        $this->app->bind(RecommendationRankingRepositoryInterface::class, RecommendationRankingRepository::class);
        $this->app->bind(RecommendationServiceInterface::class, RecommendationService::class);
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
