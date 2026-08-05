<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Listeners;

use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Jobs\DeliverGiftCardJob;
use Modules\Payment\App\Events\PaymentSucceeded;

final class ActivatePurchasedGiftCard
{
    public function __construct(private GiftCardServiceInterface $giftCards) {}

    public function handle(PaymentSucceeded $event): void
    {
        $source = $event->payment->metadata['gift_card_purchase_source_key'] ?? null;
        if (! is_string($source) || $source === '') {
            return;
        }
        $card = $this->giftCards->activatePurchased((int) $event->payment->tenant_id, $source);
        DeliverGiftCardJob::dispatch((int) $card->tenant_id, (string) $card->public_id)->afterCommit();
    }
}
