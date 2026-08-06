<?php

declare(strict_types=1);

namespace Modules\Review\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Observers\ReviewObserver;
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

    public function boot(): void
    {
        parent::boot();
        Review::observe(ReviewObserver::class);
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
