<?php

declare(strict_types=1);

namespace Modules\Review\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Contracts\ReviewReminderRepositoryInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Jobs\ReconcileReviewDeliveryRequests;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Observers\ReviewObserver;
use Modules\Review\App\Repositories\ReviewDeliveryRepository;
use Modules\Review\App\Repositories\ReviewReminderRepository;
use Modules\Review\App\Services\ReviewDeliveryService;
use Modules\Review\App\Services\ReviewModerationService;
use Modules\Review\App\Services\ReviewReminderOperationsService;
use Modules\Review\App\Services\ReviewService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReviewServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Review';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'review';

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

    /**
     * Bind the two service interfaces. Repositories are concrete-only (project
     * convention) — the container resolves them unaided.
     */
    protected function registerServices(): void
    {
        $this->app->bind(ReviewReminderRepositoryInterface::class, ReviewReminderRepository::class);
        $this->app->bind(ReviewReminderOperationsInterface::class, ReviewReminderOperationsService::class);
        $this->app->bind(ReviewServiceInterface::class, ReviewService::class);
        $this->app->bind(ReviewDeliveryInterface::class, ReviewDeliveryService::class);
        $this->app->bind(ReviewDeliveryRepositoryInterface::class,
            ReviewDeliveryRepository::class);
        $this->app->bind(ReviewModerationServiceInterface::class, ReviewModerationService::class);
    }

    public function boot(): void
    {
        parent::boot();
        // Registered here (not in register) so the observer's constructor
        // dependencies resolve after the bindings above are in place.
        Review::observe(ReviewObserver::class);
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->job(new FanOutTenantsJob(ReconcileReviewDeliveryRequests::class))->everyFiveMinutes();
        });
    }

    /**
     * Normal module config, plus this module's ACL definitions merged into
     * the global admin/tenant/vendor permission trees. The merge keys are
     * hyphenated ('tenant-acl', 'vendor-acl') even though the files on disk
     * are underscored — matches the OrderReturn/Commission convention.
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

        $this->mergeConfigFrom(
            module_path($this->name, 'config/vendor_acl.php'),
            'vendor-acl'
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
