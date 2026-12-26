<?php

declare(strict_types=1);

namespace Modules\Core\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\Contracts\CoreConfigRepositoryInterface;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Contracts\ImportTemplateServiceInterface;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\Contracts\QueueOperationRepositoryInterface;
use Modules\Core\App\Contracts\QueueOperationServiceInterface;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\Contracts\UploadSessionRepositoryInterface;
use Modules\Core\App\Contracts\WorkingHourRepositoryInterface;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Repositories\ColorRepository;
use Modules\Core\App\Repositories\CoreConfigRepository;
use Modules\Core\App\Repositories\QueueOperationRepository;
use Modules\Core\App\Repositories\TagRepository;
use Modules\Core\App\Repositories\UploadSessionRepository;
use Modules\Core\App\Repositories\WorkingHourRepository;
use Modules\Core\App\Services\ColorService;
use Modules\Core\App\Services\CoreConfigService;
use Modules\Core\App\Services\ImportTemplateService;
use Modules\Core\App\Services\PresignedUpload\PresignedUploadService;
use Modules\Core\App\Services\QueueOperationService;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Core\App\Services\TagService;
use Modules\Core\App\Services\WorkingHoursService;

class CoreServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Core';

    protected string $moduleNameLower = 'core';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerQueueMonitoring();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/migrations'));
        $this->app->make(ReferenceDataCache::class)->observe(CoreConfig::class, 'core-config');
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
     * Bind service interfaces to their implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(UploadSessionRepositoryInterface::class, UploadSessionRepository::class);
        $this->app->bind(CoreConfigRepositoryInterface::class, CoreConfigRepository::class);
        $this->app->bind(QueueOperationRepositoryInterface::class, QueueOperationRepository::class);
        $this->app->bind(WorkingHourRepositoryInterface::class, WorkingHourRepository::class);
        $this->app->when(TagService::class)->needs(CrudRepositoryInterface::class)->give(TagRepository::class);
        $this->app->when(ColorService::class)->needs(CrudRepositoryInterface::class)->give(ColorRepository::class);
        $this->app->bind(QueueOperationServiceInterface::class, QueueOperationService::class);
        $this->app->bind(ColorServiceInterface::class, ColorService::class);
        $this->app->bind(TagServiceInterface::class, TagService::class);
        $this->app->bind(CoreConfigServiceInterface::class, CoreConfigService::class);
        $this->app->bind(ImportTemplateServiceInterface::class, ImportTemplateService::class);
        $this->app->bind(PresignedUploadServiceInterface::class, PresignedUploadService::class);
        $this->app->bind(WorkingHoursServiceInterface::class, WorkingHoursService::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        // $this->commands([]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);
            $schedule->call(fn () => $this->app->make(QueueOperationRepository::class)->prune())
                ->name('prune-queue-operation-history')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => Cache::put('queue:scheduler:last-seen', now()->toIso8601String(), now()->addMinutes(10)))
                ->name('queue-scheduler-heartbeat')->everyMinute()->onOneServer();
            $queues = array_map(
                fn (string $queue): string => config('queue.default').':'.$queue,
                ['critical', 'default', 'exports', 'imports', 'webhooks', 'maintenance', 'search-telemetry'],
            );
            $schedule->command('queue:monitor', [
                'queues' => implode(',', $queues),
                '--max' => max(1, (int) config('queue.monitor_max_depth', 500)),
            ])->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        });
    }

    private function registerQueueMonitoring(): void
    {
        foreach ([JobQueued::class, JobProcessing::class, JobProcessed::class, JobFailed::class, JobExceptionOccurred::class] as $event) {
            Event::listen($event, function ($operation): void {
                $record = fn () => $this->app->make(QueueOperationService::class)->observe($operation);
                if ($operation instanceof JobQueued && DB::transactionLevel() > 0) {
                    DB::afterCommit($record);

                    return;
                }

                $record();
            });
        }

        Event::listen(QueueBusy::class, function (QueueBusy $event): void {
            $this->queueAlert('warning', 'Queue backlog exceeded configured depth.', [
                'connection' => $event->connection,
                'queue' => $event->queue,
                'size' => $event->size,
            ]);
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            $uuid = $event->job->uuid();
            $this->queueAlert('error', 'Queued job reached terminal failure.', [
                'uuid' => $uuid,
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'attempts' => $event->job->attempts(),
                'exception_type' => $event->exception::class,
            ]);

            if ($uuid === null) {
                return;
            }

            try {
                if (Schema::hasTable('held_background_work')) {
                    DB::table('held_background_work')->where('work_key', hash('sha256', $uuid))
                        ->where('status', 4)->update([
                            'status' => 3,
                            'queue_payload' => null,
                            'quarantined_reason' => 'Held work replay failed.',
                            'updated_at' => now(),
                        ]);
                }
            } catch (\Throwable $exception) {
                Log::warning('Could not update held work after terminal failure.', [
                    'uuid' => $uuid,
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }

    private function queueAlert(string $level, string $message, array $context): void
    {
        Log::log($level, $message, $context);
        if (! config('queue.send_operations_alerts')) {
            return;
        }

        try {
            if (Cache::add('queue:alert:'.sha1($message.':'.($context['queue'] ?? '')), true, now()->addMinutes(5))) {
                Log::channel('queue_ops')->log($level, $message, $context);
            }
        } catch (\Throwable $exception) {
            Log::warning('Queue operations alert delivery failed.', ['exception_type' => $exception::class]);
        }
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
            module_path($this->moduleName, 'config/core_config.php'),
            'core_config'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/tenant_acl.php'),
            'tenant-acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/vendor_acl.php'),
            'vendor-acl'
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

    protected function mergeConfigFrom($path, $key)
    {
        $config = $this->app->make('config');

        $config->set($key, array_merge(
            require $path,
            $config->get($key, [])
        ));
    }
}
