<?php

declare(strict_types=1);

namespace Modules\Refund\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

final class ReconcileRefundWork implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly ?int $refundId = null)
    {
        $this->onQueue($refundId === null ? 'maintenance' : 'critical');
    }

    public function handle(RefundServiceInterface $refunds): void
    {
        if ($this->refundId === null) {
            Refund::query()->where('tenant_id', $this->tenantId)->where('status', RefundStatus::PENDING)
                ->whereNull('dispatch_started_at')->whereNull('provider_refund_id')->orderBy('updated_at')->orderBy('id')
                ->limit(50)->get()->each(function (Refund $refund) use ($refunds): void {
                    try {
                        $refunds->process($refund);
                    } catch (\Throwable $error) {
                        report($error);
                    } finally {
                        // Rotate unresolved rows so one missing gateway cannot
                        // starve later durable work in another order.
                        $refund->touch();
                    }
                });
        }

        Refund::query()->where('tenant_id', $this->tenantId)->where('status', RefundStatus::SUCCEEDED)
            ->whereNotNull('effects_requested_at')->whereNull('effects_published_at')
            ->when($this->refundId !== null, fn ($query) => $query->whereKey($this->refundId))
            ->orderBy('updated_at')->orderBy('id')->limit(50)->get()->each(function (Refund $refund) use ($refunds): void {
                try {
                    Cache::lock("refund:publish:{$this->tenantId}:{$refund->id}", 120)
                        ->get(fn () => $refunds->publishSettledEffects($refund));
                } catch (\Throwable $error) {
                    $refund->touch();
                    report($error);
                }
            });
    }
}
