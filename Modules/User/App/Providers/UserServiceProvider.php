<?php

declare(strict_types=1);

namespace Modules\User\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\User\App\Console\Commands\AuditCustomerIdentityCommand;
use Modules\User\App\Console\Commands\PruneUserExportJobsCommand;
use Modules\User\App\Contracts\CentralCustomerRegistrationInterface;
use Modules\User\App\Contracts\CohortAcquisitionReadInterface;
use Modules\User\App\Contracts\CohortAcquisitionRepositoryInterface;
use Modules\User\App\Contracts\CustomerAccountDispositionInterface;
use Modules\User\App\Contracts\CustomerAccountDispositionRepositoryInterface;
use Modules\User\App\Contracts\CustomerDataExportInterface;
use Modules\User\App\Contracts\CustomerDataExportRepositoryInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseRepositoryInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseServiceInterface;
use Modules\User\App\Contracts\CustomerIdentityAuditRepositoryInterface;
use Modules\User\App\Contracts\CustomerIdentityAuditServiceInterface;
use Modules\User\App\Contracts\CustomerSessionRepositoryInterface;
use Modules\User\App\Contracts\OtpRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Contracts\UserAddressRepositoryInterface;
use Modules\User\App\Contracts\UserAddressServiceInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Jobs\PurgeErasedCustomerPhoto;
use Modules\User\App\Models\CustomerSession;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\User\App\Observers\CohortRelationshipObserver;
use Modules\User\App\Observers\UserObserver;
use Modules\User\App\Repositories\CohortAcquisitionRepository;
use Modules\User\App\Repositories\CustomerAccountDispositionRepository;
use Modules\User\App\Repositories\CustomerDataExportRepository;
use Modules\User\App\Repositories\CustomerDuplicateCaseRepository;
use Modules\User\App\Repositories\CustomerIdentityAuditRepository;
use Modules\User\App\Repositories\CustomerSessionRepository;
use Modules\User\App\Repositories\OtpRepository;
use Modules\User\App\Repositories\TenantCustomerRepository;
use Modules\User\App\Repositories\UserAddressRepository;
use Modules\User\App\Repositories\UserRepository;
use Modules\User\App\Services\CentralCustomerRegistrationService;
use Modules\User\App\Services\CohortAcquisitionReadService;
use Modules\User\App\Services\CustomerAccountDispositionService;
use Modules\User\App\Services\CustomerDataExportService;
use Modules\User\App\Services\CustomerDuplicateCaseService;
use Modules\User\App\Services\CustomerIdentityAuditService;
use Modules\User\App\Services\TenantCustomerService;
use Modules\User\App\Services\UserAddressService;
use Modules\User\App\Services\UserService;

class UserServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'User';

    protected string $moduleNameLower = 'user';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/migrations'));
        $this->registerObservers();
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->registerServices();
    }

    /**
     * Register service bindings.
     */
    protected function registerServices(): void
    {
        $this->app->bind(OtpRepositoryInterface::class, OtpRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(CohortAcquisitionRepositoryInterface::class, CohortAcquisitionRepository::class);
        $this->app->bind(CustomerAccountDispositionRepositoryInterface::class, CustomerAccountDispositionRepository::class);
        $this->app->bind(CustomerDuplicateCaseRepositoryInterface::class, CustomerDuplicateCaseRepository::class);
        $this->app->bind(CustomerDataExportRepositoryInterface::class, CustomerDataExportRepository::class);
        $this->app->bind(CustomerIdentityAuditRepositoryInterface::class, CustomerIdentityAuditRepository::class);
        $this->app->bind(TenantCustomerRepositoryInterface::class, TenantCustomerRepository::class);
        $this->app->bind(CohortAcquisitionReadInterface::class, CohortAcquisitionReadService::class);
        $this->app->bind(CentralCustomerRegistrationInterface::class, CentralCustomerRegistrationService::class);
        $this->app->bind(CustomerIdentityAuditServiceInterface::class, CustomerIdentityAuditService::class);
        $this->app->bind(CustomerDuplicateCaseServiceInterface::class, CustomerDuplicateCaseService::class);
        $this->app->bind(CustomerAccountDispositionInterface::class, CustomerAccountDispositionService::class);
        $this->app->bind(CustomerDataExportInterface::class, CustomerDataExportService::class);
        $this->app->bind(TenantCustomerServiceInterface::class, TenantCustomerService::class);
        $this->app->bind(
            UserServiceInterface::class,
            UserService::class
        );

        $this->app->bind(UserAddressRepositoryInterface::class, UserAddressRepository::class);
        $this->app->bind(CustomerSessionRepositoryInterface::class, CustomerSessionRepository::class);
        $this->app->bind(
            UserAddressServiceInterface::class,
            UserAddressService::class
        );
    }

    protected function registerObservers(): void
    {
        TenantCustomer::observe(CohortRelationshipObserver::class);
        User::observe(UserObserver::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            PruneUserExportJobsCommand::class,
            AuditCustomerIdentityCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command(PruneUserExportJobsCommand::class)
                ->hourly()
                ->onOneServer()
                ->withoutOverlapping();
            $schedule->command('model:prune', ['--model' => [CustomerSession::class]])->daily()->onOneServer();
            $schedule->call(function (): void {
                $pending = User::withoutGlobalScopes()->whereNotNull('account_erased_at')->whereNotNull('erasure_photo_path')
                    ->select('id')->lazyById();
                foreach ($pending as $user) {
                    PurgeErasedCustomerPhoto::dispatch((int) $user->id);
                }
            })->name('users:purge-erased-customer-photos')->hourly()->onOneServer()->withoutOverlapping();
        });
    }

    /**
     * Register translations.
     */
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

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([module_path($this->moduleName, 'config/config.php') => config_path($this->moduleNameLower.'.php')], 'config');
        $this->mergeConfigFrom(module_path($this->moduleName, 'config/config.php'), $this->moduleNameLower);
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/acl.php'),
            'acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/tenant_acl.php'),
            'tenant-acl'
        );
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->moduleNameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);

        $componentNamespace = str_replace('/', '\\', config('modules.namespace').'\\'.$this->moduleName.'\\'.config('modules.paths.generator.component-class.path'));
        Blade::componentNamespace($componentNamespace, $this->moduleNameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->moduleNameLower)) {
                $paths[] = $path.'/modules/'.$this->moduleNameLower;
            }
        }

        return $paths;
    }
}
