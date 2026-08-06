<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Modules\MediaUpload\App\Contracts\MediaServiceInterface;
use Modules\MediaUpload\App\Jobs\SweepOrphanedMediaJob;
use Modules\MediaUpload\App\Services\MediaService;

class MediaUploadServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'MediaUpload';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'mediaupload';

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
        $this->mergeConfigFrom(module_path($this->name, 'config/config.php'), 'mediaupload');
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant_acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
        $this->app->bind(MediaServiceInterface::class, MediaService::class);
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->job(new SweepOrphanedMediaJob())->hourly();
        });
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
