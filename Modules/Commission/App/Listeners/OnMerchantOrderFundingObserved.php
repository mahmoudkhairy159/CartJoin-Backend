<?php

declare(strict_types=1);

namespace Modules\Commission\App\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Jobs\RefreshCommissionAvailability;
use Modules\Payment\App\Events\MerchantOrderFundingObserved;

final class OnMerchantOrderFundingObserved
{
    public function handle(MerchantOrderFundingObserved $event): void
    {
        foreach (array_unique($event->orderIds) as $id) {
            try {
                RefreshCommissionAvailability::dispatch($event->tenantId, $id);
            } catch (\Throwable $e) {
                Log::warning('Deferred funded commission dispatch.', ['order_id' => $id, 'error_class' => $e::class]);
            }
        }
    }
}
