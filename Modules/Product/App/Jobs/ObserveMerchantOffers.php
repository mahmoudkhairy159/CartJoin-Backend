<?php

declare(strict_types=1);

namespace Modules\Product\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;

final class ObserveMerchantOffers implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $tenantId, public readonly int $afterId = 0)
    {
        $this->onQueue('maintenance');
    }

    public function handle(MerchantOfferEvidenceInterface $service): void
    {
        $page = $service->reconcilePage($this->tenantId, $this->afterId);
        if ($page['more']) {
            self::dispatch($this->tenantId, $page['next']);
        }
    }
}
