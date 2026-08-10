<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Notifications\GiftCardDeliveryNotification;

final class DeliverGiftCardJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels,TenantAwareJob;

    public int $tries = 5;

    public function __construct(public readonly int $tenantId, public readonly string $publicId)
    {
        $this->onQueue((string) config('giftcard.queues.delivery', 'critical'));
    }

    public function handle(): void
    {
        $card = GiftCard::query()->where('tenant_id', $this->tenantId)->where('public_id', $this->publicId)->firstOrFail();
        if ($card->delivered_at) {
            return;
        }
        $encrypted = Cache::pull('gift-card-delivery:'.$card->public_id);
        if (! is_string($encrypted)) {
            throw new \RuntimeException('Gift-card delivery proof is unavailable.');
        }
        $raw = Crypt::decryptString($encrypted);
        Notification::route('mail', $card->recipient_email)->notify(new GiftCardDeliveryNotification($raw, $card->masked_code, (string) $card->initial_balance));
        $card->update(['delivered_at' => now()]);
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }
}
