<?php

declare(strict_types=1);

namespace Modules\Payment\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Listeners\ConfirmOrderOnPaymentSucceeded;
use Modules\Payment\App\Listeners\FailOrderOnPaymentFailed;
use Modules\Payment\App\Listeners\NotifyBuyerOfManualCaptureRejection;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        PaymentSucceeded::class => [
            ConfirmOrderOnPaymentSucceeded::class,
        ],
        PaymentFailed::class => [
            FailOrderOnPaymentFailed::class,
        ],
        ManualCaptureRejected::class => [
            NotifyBuyerOfManualCaptureRejection::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * Laravel's automatic event discovery only applies when the running
     * class IS the framework's base EventServiceProvider — subclasses like
     * this one are never auto-discovered regardless of this flag. Listeners
     * MUST be registered explicitly above (BUG-001).
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
