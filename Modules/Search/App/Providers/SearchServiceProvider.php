<?php

declare(strict_types=1);

namespace Modules\Search\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Search\App\Contracts\SearchClickServiceInterface;
use Modules\Search\App\Contracts\SearchQueryLogRepositoryInterface;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\Jobs\PruneSearchQueryLogs;
use Modules\Search\App\Repositories\SearchQueryLogRepository;
use Modules\Search\App\Services\SearchClickService;
use Modules\Search\App\Services\SearchService;

/**
 * Replaces the nwidart scaffold provider. Shape mirrors SettingsServiceProvider
 * (the nearest prior from-scratch IMPLEMENT module): registerServices for interface
 * bindings, registerConfig for ACL merges, registerTranslations for lang files,
 * loadMigrationsFrom for the search_query_logs table.
 */
class SearchServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Search';

    protected string $moduleNameLower = 'search';

    public function boot(): void
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/migrations'));
        $this->callAfterResolving(Schedule::class, static fn (Schedule $schedule) => $schedule
            ->job(new PruneSearchQueryLogs)->dailyAt('03:30')->withoutOverlapping());
    }

    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->registerServices();
    }

    /**
     * Bind the Search service interface to its implementation.
     */
    protected function registerServices(): void
    {
        $this->app->bind(SearchClickServiceInterface::class, SearchClickService::class);
        $this->app->bind(SearchQueryLogRepositoryInterface::class, SearchQueryLogRepository::class);
        $this->app->bind(SearchServiceInterface::class, SearchService::class);
    }

    /**
     * Merge this module's config into the platform-wide keys.
     *
     * - `search` holds the module config.
     * - `acl` is the admin permission tree.
     * - `tenant-acl` is the tenant permission tree.
     *
     * The tenant key is hyphenated because App\Helpers\Core::getTenantACL()
     * reads config('tenant-acl'); merging under 'tenant_acl' would hide these
     * permissions from the tenant role editor entirely.
     *
     * No vendor-acl key: Search has no vendor surface in this MVP.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/config.php'),
            $this->moduleNameLower
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/acl.php'),
            'acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/tenant_acl.php'),
            'tenant-acl'
        );
    }

    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'lang'), $this->moduleNameLower);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'lang'));
        }
    }
}
