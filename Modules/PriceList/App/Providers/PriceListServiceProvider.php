<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\PriceList\App\Console\BackfillPriceListVersions;
use Modules\PriceList\App\Console\ReconcilePriceListAudiences;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\ContractCatalogRepositoryInterface;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewInterface;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewRepositoryInterface;
use Modules\PriceList\App\Contracts\ManageContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListCsvRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListCsvServiceInterface;
use Modules\PriceList\App\Contracts\PriceListItemRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;
use Modules\PriceList\App\Contracts\PriceListRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Contracts\PriceListSelectionRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Contracts\PriceListVersionRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Contracts\UserGroupRepositoryInterface;
use Modules\PriceList\App\Contracts\UserGroupSegmentVersionRepositoryInterface;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementRepositoryInterface;
use Modules\PriceList\App\Jobs\EvaluateGroupSegments;
use Modules\PriceList\App\Models\PriceListCsvRun;
use Modules\PriceList\App\Repositories\ContractCatalogRepository;
use Modules\PriceList\App\Repositories\CustomerSegmentPreviewRepository;
use Modules\PriceList\App\Repositories\PriceListCsvRepository;
use Modules\PriceList\App\Repositories\PriceListItemRepository;
use Modules\PriceList\App\Repositories\PriceListRepository;
use Modules\PriceList\App\Repositories\PriceListSelectionRepository;
use Modules\PriceList\App\Repositories\PriceListVersionRepository;
use Modules\PriceList\App\Repositories\UserGroupRepository;
use Modules\PriceList\App\Repositories\UserGroupSegmentVersionRepository;
use Modules\PriceList\App\Repositories\VendorPriceListAgreementRepository;
use Modules\PriceList\App\Services\ContractCatalog;
use Modules\PriceList\App\Services\CustomerSegmentPreviewService;
use Modules\PriceList\App\Services\ManageContractCatalog;
use Modules\PriceList\App\Services\PriceListCsvService;
use Modules\PriceList\App\Services\PriceListPolicy;
use Modules\PriceList\App\Services\PriceListResolver;
use Modules\PriceList\App\Services\PriceListService;
use Modules\PriceList\App\Services\PriceListVersionService;
use Modules\PriceList\App\Services\UserGroupService;
use Modules\PriceList\App\Services\VendorPriceListAgreementService;
use Nwidart\Modules\Support\ModuleServiceProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class PriceListServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'PriceList';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'pricelist';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [BackfillPriceListVersions::class, ReconcilePriceListAudiences::class];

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

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [PriceListCsvRun::class]])
                ->daily()->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(EvaluateGroupSegments::class))->hourly();
        });
    }

    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->scoped(PriceListPolicy::class);
        $this->app->bind(ContractCatalogRepositoryInterface::class, ContractCatalogRepository::class);
        $this->app->bind(CustomerSegmentPreviewRepositoryInterface::class, CustomerSegmentPreviewRepository::class);
        $this->app->bind(PriceListCsvRepositoryInterface::class, PriceListCsvRepository::class);
        $this->app->bind(PriceListItemRepositoryInterface::class, PriceListItemRepository::class);
        $this->app->bind(PriceListRepositoryInterface::class, PriceListRepository::class);
        $this->app->bind(PriceListSelectionRepositoryInterface::class, PriceListSelectionRepository::class);
        $this->app->bind(PriceListVersionRepositoryInterface::class, PriceListVersionRepository::class);
        $this->app->bind(UserGroupRepositoryInterface::class, UserGroupRepository::class);
        $this->app->bind(UserGroupSegmentVersionRepositoryInterface::class, UserGroupSegmentVersionRepository::class);
        $this->app->bind(VendorPriceListAgreementRepositoryInterface::class, VendorPriceListAgreementRepository::class);
        $this->app->alias(PriceListPolicy::class, PriceListPolicyInterface::class);
        $this->app->bind(ContractCatalogInterface::class, ContractCatalog::class);
        $this->app->bind(CustomerSegmentPreviewInterface::class, CustomerSegmentPreviewService::class);
        $this->app->bind(ManageContractCatalogInterface::class, ManageContractCatalog::class);
        $this->app->bind(VendorPriceListAgreementInterface::class, VendorPriceListAgreementService::class);
        $this->app->bind(PriceListResolverInterface::class, PriceListResolver::class);
        $this->app->bind(UserGroupServiceInterface::class, UserGroupService::class);
        $this->app->bind(PriceListServiceInterface::class, PriceListService::class);
        $this->app->bind(PriceListVersionServiceInterface::class, PriceListVersionService::class);
        $this->app->bind(PriceListCsvServiceInterface::class, PriceListCsvService::class);
    }

    /**
     * Override registerConfig to additionally merge acl.php / tenant_acl.php
     * into the GLOBAL `acl` / `tenant-acl` config keys (the parent only
     * registers them under the module namespace, which never reaches the
     * permission catalog). Mirrors the FlashSale provider and the 024/037
     * post-merge fix: `App\Helpers\Core::getTenantACL()` reads `tenant-acl`
     * (hyphenated), not `tenant_acl`.
     */
    protected function registerConfig(): void
    {
        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $configKey = str_replace(DIRECTORY_SEPARATOR, '.', $config);
                    $configKey = str_replace('.php', '', $configKey);

                    $segments = explode('.', $this->nameLower.'.'.$configKey);
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);
                    $this->merge_config_from($file->getPathname(), $key);

                    if ($config === 'acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
                    }

                    if ($config === 'tenant_acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
                    }

                    if ($config === 'vendor_acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
                    }
                }
            }
        }
    }

    protected function merge_config_from(string $path, string $key): void
    {
        if (app()->configurationIsCached()) {
            return;
        }

        $existing = config($key, []);
        $moduleConfig = require $path;

        config([$key => array_replace_recursive($existing, $moduleConfig)]);
    }
}
