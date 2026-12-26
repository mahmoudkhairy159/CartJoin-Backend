<?php

declare(strict_types=1);

namespace Modules\Seo\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Seo\App\Contracts\SeoMetaOverrideRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectDiagnosticsInterface;
use Modules\Seo\App\Contracts\SeoRedirectMissRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectServiceInterface;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoSettingsServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Contracts\StorefrontRedirectResolverInterface;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Seo\App\Jobs\PurgeSeoRedirectMissesJob;
use Modules\Seo\App\Repositories\SeoMetaOverrideRepository;
use Modules\Seo\App\Repositories\SeoRedirectMissRepository;
use Modules\Seo\App\Repositories\SeoRedirectRepository;
use Modules\Seo\App\Services\SeoRedirectDiagnostics;
use Modules\Seo\App\Services\SeoRedirectService;
use Modules\Seo\App\Services\SeoService;
use Modules\Seo\App\Services\SeoSettingsService;
use Modules\Seo\App\Services\SeoStructuredDataService;
use Modules\Seo\App\Services\SitemapGeneratorService;
use Modules\Seo\App\Services\StorefrontRedirectResolver;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SeoServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Seo';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'seo';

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

    public function register(): void
    {
        parent::register();
        $this->registerServices();
    }

    public function boot(): void
    {
        parent::boot();
        $this->registerSchedules();
    }

    /**
     * Bind the service interfaces. Repositories are concrete-only
     * (project convention) — the container resolves them unaided.
     */
    protected function registerServices(): void
    {
        $this->app->bind(SeoRedirectDiagnosticsInterface::class, SeoRedirectDiagnostics::class);
        $this->app->bind(SeoRedirectServiceInterface::class, SeoRedirectService::class);
        $this->app->bind(StorefrontRedirectResolverInterface::class, StorefrontRedirectResolver::class);
        $this->app->bind(SeoRedirectMissRepositoryInterface::class, SeoRedirectMissRepository::class);
        $this->app->bind(SeoRedirectRepositoryInterface::class, SeoRedirectRepository::class);
        $this->app->bind(SeoMetaOverrideRepositoryInterface::class, SeoMetaOverrideRepository::class);
        $this->app->bind(SeoServiceInterface::class, SeoService::class);
        $this->app->bind(SeoSettingsServiceInterface::class, SeoSettingsService::class);
        $this->app->bind(SitemapGeneratorServiceInterface::class, SitemapGeneratorService::class);
        $this->app->bind(SeoStructuredDataServiceInterface::class, SeoStructuredDataService::class);
    }

    /**
     * Nightly sitemap regeneration for every active tenant (REQ-072-002).
     * Uses the same `$this->app->booted(...)` pattern FlashSale uses, since
     * the scheduler is only available after the app has booted. The queue is
     * passed as the second arg to `job()` (Loyalty's pattern) — CallbackEvent
     * has no `onQueue()` mutator.
     */
    protected function registerSchedules(): void
    {
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);
            $schedule->job(new PurgeSeoRedirectMissesJob, 'maintenance')->dailyAt('02:45')->onOneServer();
            $schedule->job(new FanOutTenantsJob(GenerateSitemapJob::class))->dailyAt('02:30');
        });
    }

    /**
     * Normal module config, plus this module's ACL definitions merged into
     * the global admin/tenant permission trees. The merge keys are
     * hyphenated ('tenant-acl') even though the file on disk is underscored
     * — matches the Review/OrderReturn convention.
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
