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

final class ReconcileReturnRefunds implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(ReturnServiceInterface $returns): void
    {
        ReturnRequest::where('tenant_id', $this->tenantId)
            ->whereIn('status', [ReturnStatus::RECEIVED->value, ReturnStatus::RESTOCKED->value, ReturnStatus::REFUNDED->value])
            ->where(fn ($query) => $query->where('refund_next_attempt_at', '<=', now())
                ->orWhere(fn ($legacy) => $legacy->whereNull('refund_progress')->whereHas('refunds')))
            ->chunkById(200, function ($batch) use ($returns): void {
                foreach ($batch as $return) {
                    try {
                        $returns->reconcileRefund($this->tenantId, (int) $return->id);
                    } catch (\Throwable $error) {
                        Log::warning('Return refund reconciliation deferred.', ['tenant_id' => $this->tenantId,
                            'return_request_id' => (int) $return->id, 'error_class' => $error::class]);
                    }
                }
            });
    }
}
