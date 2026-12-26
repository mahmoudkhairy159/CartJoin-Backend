<?php

declare(strict_types=1);

namespace Modules\Review\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Review\App\Contracts\ProductAnswerRepositoryInterface;
use Modules\Review\App\Contracts\ProductQuestionRepositoryInterface;
use Modules\Review\App\Contracts\ProductRatingSummaryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewCustomerDispositionInterface;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Contracts\ReviewReminderRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReportRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReportServiceInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Contracts\ReviewResponseRepositoryInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Jobs\ReconcileProductRatings;
use Modules\Review\App\Jobs\ReconcileReviewDeliveryRequests;
use Modules\Review\App\Jobs\ReconcileReviewImages;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Observers\ReviewObserver;
use Modules\Review\App\Repositories\ProductAnswerRepository;
use Modules\Review\App\Repositories\ProductQuestionRepository;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Review\App\Repositories\ReviewDeliveryRepository;
use Modules\Review\App\Repositories\ReviewReminderRepository;
use Modules\Review\App\Repositories\ReviewReportRepository;
use Modules\Review\App\Repositories\ReviewRepository;
use Modules\Review\App\Repositories\ReviewResponseRepository;
use Modules\Review\App\Services\ReviewCustomerDisposition;
use Modules\Review\App\Services\ReviewDeliveryService;
use Modules\Review\App\Services\ReviewModerationService;
use Modules\Review\App\Services\ReviewReminderOperationsService;
use Modules\Review\App\Services\ReviewReportService;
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

    protected function registerServices(): void
    {
        $this->app->bind(ReviewReportRepositoryInterface::class, ReviewReportRepository::class);
        $this->app->bind(ProductAnswerRepositoryInterface::class, ProductAnswerRepository::class);
        $this->app->bind(ProductRatingSummaryRepositoryInterface::class, ProductRatingSummaryRepository::class);
        $this->app->bind(ReviewResponseRepositoryInterface::class, ReviewResponseRepository::class);
        $this->app->bind(ReviewReminderRepositoryInterface::class, ReviewReminderRepository::class);
        $this->app->bind(ReviewReminderOperationsInterface::class, ReviewReminderOperationsService::class);
        $this->app->bind(ReviewRepositoryInterface::class, ReviewRepository::class);
        $this->app->bind(ProductQuestionRepositoryInterface::class, ProductQuestionRepository::class);
        $this->app->bind(ReviewServiceInterface::class, ReviewService::class);
        $this->app->bind(ReviewDeliveryInterface::class, ReviewDeliveryService::class);
        $this->app->bind(ReviewDeliveryRepositoryInterface::class,
            ReviewDeliveryRepository::class);
        $this->app->bind(ReviewModerationServiceInterface::class, ReviewModerationService::class);
        $this->app->bind(ReviewCustomerDispositionInterface::class, ReviewCustomerDisposition::class);
        $this->app->bind(ReviewReportServiceInterface::class, ReviewReportService::class);
    }

    public function boot(): void
    {
        parent::boot();
        // Registered here (not in register) so the observer's constructor
        // dependencies resolve after the bindings above are in place.
        Review::observe(ReviewObserver::class);
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);
            $schedule->job(new FanOutTenantsJob(ReconcileReviewDeliveryRequests::class))->everyFiveMinutes();
            $schedule->job(new FanOutTenantsJob(ReconcileReviewImages::class))->everyFifteenMinutes();
            $schedule->job(new FanOutTenantsJob(ReconcileProductRatings::class))->daily();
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
