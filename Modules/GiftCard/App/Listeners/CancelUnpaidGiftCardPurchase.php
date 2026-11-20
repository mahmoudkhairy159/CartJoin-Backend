<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;
use Modules\Payment\App\Events\PaymentFailed;

final class CancelUnpaidGiftCardPurchase implements ShouldQueue
{
    public string $queue = 'critical';

    public bool $afterCommit = true;

    public function __construct(private readonly GiftCardPurchaseService $purchases) {}

    public function handle(PaymentFailed $event): void
    {
        $this->purchases->paymentFailed($event->payment);
    }
}
