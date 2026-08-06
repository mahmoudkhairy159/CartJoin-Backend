<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderFailed;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Wallet\App\Listeners\ApplySuccessfulWalletRefund;
use Modules\Wallet\App\Listeners\ReleaseWalletOnOrderCancelled;
use Modules\Wallet\App\Listeners\ReleaseWalletOnOrderFailed;
use Modules\Wallet\App\Listeners\ReleaseWalletOnPaymentFailed;

/**
 * Wallet event service provider (T090).
 *
 * Cross-module listeners are declared explicitly so the wiring is visible;
 * internal Wallet events are discovered via $shouldDiscoverEvents.
 */
class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        RefundSucceeded::class => [ApplySuccessfulWalletRefund::class],
        OrderCancelled::class => [ReleaseWalletOnOrderCancelled::class],
        OrderFailed::class => [ReleaseWalletOnOrderFailed::class],
        PaymentFailed::class => [ReleaseWalletOnPaymentFailed::class],
    ];

    protected static $shouldDiscoverEvents = true;

    protected function configureEmailVerification(): void {}
}
