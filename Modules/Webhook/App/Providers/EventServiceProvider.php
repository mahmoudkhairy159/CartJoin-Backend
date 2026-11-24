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
use Modules\Webhook\App\Listeners\RecordOutboundWebhook;

final class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        OrderPlaced::class => [RecordOutboundWebhook::class],
        OrderConfirmed::class => [RecordOutboundWebhook::class],
        OrderStatusChanged::class => [RecordOutboundWebhook::class],
        OrderCancelled::class => [RecordOutboundWebhook::class],
        OrderDelivered::class => [RecordOutboundWebhook::class],
        PaymentSucceeded::class => [RecordOutboundWebhook::class],
        PaymentFailed::class => [RecordOutboundWebhook::class],
        RefundSucceeded::class => [RecordOutboundWebhook::class],
        ShipmentStatusChanged::class => [RecordOutboundWebhook::class],
        LowStockThresholdReached::class => [RecordOutboundWebhook::class],
        ReviewPublished::class => [RecordOutboundWebhook::class],
        ReturnStatusChanged::class => [RecordOutboundWebhook::class],
        UserRegistered::class => [RecordOutboundWebhook::class],
    ];

    protected static $shouldDiscoverEvents = false;
}
