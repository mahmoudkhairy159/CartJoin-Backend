<?php

declare(strict_types=1);

namespace Modules\Cms\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Modules\Cms\App\Contracts\CmsEditorPreviewInterface;
use Modules\Cms\App\Contracts\CmsPageRepositoryInterface;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Contracts\CmsPublicationRepositoryInterface;
use Modules\Cms\App\Contracts\ContentBlockRepositoryInterface;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuRepositoryInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Jobs\FanOutScheduledCmsPagesJob;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageMedia;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Repositories\CmsPageRepository;
use Modules\Cms\App\Repositories\CmsPublicationRepository;
use Modules\Cms\App\Repositories\ContentBlockRepository;
use Modules\Cms\App\Repositories\NavigationMenuRepository;
use Modules\Cms\App\Services\CmsEditorPreviewService;
use Modules\Cms\App\Services\CmsPageService;
use Modules\Cms\App\Services\ContentBlockService;
use Modules\Cms\App\Services\NavigationMenuService;
use Modules\Core\App\Services\PresignedUpload\ModelRegistry;
use Modules\Core\App\Services\ReferenceDataCache;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CmsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Cms';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'cms';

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

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    public function boot(): void
    {
        parent::boot();
        ModelRegistry::register('CmsPageMedia', CmsPageMedia::class);
        $cache = $this->app->make(ReferenceDataCache::class);
        $tenantId = fn (Model $model): int => (int) $model->getAttribute('tenant_id');
        $cache->observe(CmsPage::class, 'cms-pages', $tenantId);
        $cache->observe(ContentBlock::class, 'cms-content', $tenantId);
        $cache->observe(NavigationMenu::class, 'cms-navigation', $tenantId);
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->job(new FanOutScheduledCmsPagesJob, 'maintenance')->everyMinute();
        });
    }

    /**
     * Bind service contracts to their concrete implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(CmsPageRepositoryInterface::class, CmsPageRepository::class);
        $this->app->bind(CmsPublicationRepositoryInterface::class, CmsPublicationRepository::class);
        $this->app->bind(ContentBlockRepositoryInterface::class, ContentBlockRepository::class);
        $this->app->bind(NavigationMenuRepositoryInterface::class, NavigationMenuRepository::class);
        $this->app->bind(CmsEditorPreviewInterface::class, CmsEditorPreviewService::class);
        $this->app->bind(CmsPageServiceInterface::class, CmsPageService::class);
        $this->app->bind(ContentBlockServiceInterface::class, ContentBlockService::class);
        $this->app->bind(NavigationMenuServiceInterface::class, NavigationMenuService::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config, then
     * merges the ACL definitions into the global acl/tenant-acl keys so every
     * permission the module's routes gate on is discoverable (REQ-043-006).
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
}
