<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;

final class ExpireIdleReturns implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(ReturnServiceInterface $returns): void
    {
        ReturnRequest::where('tenant_id', $this->tenantId)
            ->whereIn('status', [ReturnStatus::PENDING->value, ReturnStatus::APPROVED->value])
            ->where('expires_at', '<=', now())
            ->whereDoesntHave('shipments')->whereDoesntHave('receipts')
            ->chunkById(100, function ($batch) use ($returns): void {
                foreach ($batch as $return) {
                    try {
                        $returns->expire($return);
                    } catch (\Throwable $error) {
                        Log::warning('Return expiration deferred.', [
                            'tenant_id' => $this->tenantId, 'return_id' => $return->id, 'error_class' => $error::class,
                        ]);
                    }
                }
            });
    }
}
