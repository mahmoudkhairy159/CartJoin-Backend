<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\OrderReturn\App\Events\ReturnStatusChanged;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Review\App\Events\ReviewPublished;
use Modules\Shipping\App\Events\ShipmentStatusChanged;
use Modules\User\App\Events\UserRegistered;
use Modules\Webhook\App\Listeners\DispatchOutboundWebhook;

final class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        OrderPlaced::class => [DispatchOutboundWebhook::class],
        OrderConfirmed::class => [DispatchOutboundWebhook::class],
        OrderStatusChanged::class => [DispatchOutboundWebhook::class],
        OrderCancelled::class => [DispatchOutboundWebhook::class],
        OrderDelivered::class => [DispatchOutboundWebhook::class],
        PaymentSucceeded::class => [DispatchOutboundWebhook::class],
        PaymentFailed::class => [DispatchOutboundWebhook::class],
        RefundSucceeded::class => [DispatchOutboundWebhook::class],
        ShipmentStatusChanged::class => [DispatchOutboundWebhook::class],
        LowStockThresholdReached::class => [DispatchOutboundWebhook::class],
        ReviewPublished::class => [DispatchOutboundWebhook::class],
        ReturnStatusChanged::class => [DispatchOutboundWebhook::class],
        UserRegistered::class => [DispatchOutboundWebhook::class],
    ];

    protected static $shouldDiscoverEvents = false;
}
