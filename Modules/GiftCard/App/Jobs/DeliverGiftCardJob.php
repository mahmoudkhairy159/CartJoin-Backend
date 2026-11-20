<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\GiftCard\App\Services\GiftCardDeliveryService;

final class DeliverGiftCardJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 75;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $tenantId, public readonly string $publicId)
    {
        $this->onQueue((string) config('giftcard.queues.delivery', 'critical'));
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->publicId;
    }

    public function handle(GiftCardDeliveryService $delivery): void
    {
        $delivery->send($this->tenantId, $this->publicId);
    }
}
