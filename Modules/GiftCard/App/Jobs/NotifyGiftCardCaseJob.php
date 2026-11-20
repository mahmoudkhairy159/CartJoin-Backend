<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\GiftCard\App\Services\GiftCardCaseNotifier;

final class NotifyGiftCardCaseJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 4;

    public int $uniqueFor = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $publicId,
        public readonly int $sequence,
    ) {
        $this->onQueue('critical');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->publicId.':'.$this->sequence;
    }

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function handle(GiftCardCaseNotifier $notifier): void
    {
        $notifier->send($this->tenantId, $this->publicId, $this->sequence);
    }
}
