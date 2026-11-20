<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;
use Modules\Refund\App\Events\RefundSucceeded;

final class ReverseRefundedGiftCardPurchase implements ShouldQueue
{
    public string $queue = 'critical';

    public bool $afterCommit = true;

    public function __construct(private readonly GiftCardPurchaseService $purchases) {}

    public function handle(RefundSucceeded $event): void
    {
        $this->purchases->refundSettled($event->refund);
    }
}
