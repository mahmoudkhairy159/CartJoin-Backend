<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\GiftCard\App\Listeners\ActivatePurchasedGiftCard;
use Modules\GiftCard\App\Listeners\CancelUnpaidGiftCardPurchase;
use Modules\GiftCard\App\Listeners\ReverseRefundedGiftCardPurchase;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        PaymentSucceeded::class => [ActivatePurchasedGiftCard::class],
        PaymentFailed::class => [CancelUnpaidGiftCardPurchase::class],
        RefundSucceeded::class => [ReverseRefundedGiftCardPurchase::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
