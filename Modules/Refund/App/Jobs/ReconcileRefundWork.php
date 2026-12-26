<?php

declare(strict_types=1);

namespace Modules\Refund\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Services\RefundReconciliationCheck;
use Modules\Refund\App\Services\RefundService;

final class ReconcileRefundWork implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly ?int $refundId = null)
    {
        $this->onQueue($refundId === null ? 'maintenance' : 'critical');
    }

    public function handle(RefundServiceInterface $refunds): void
    {
        if ($this->refundId === null) {
            $this->discoverAgedDispatches();
            app(RefundReconciliationCheck::class)->reconcileRetainedEvents($this->tenantId);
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
        } else {
            $refund = Refund::query()->where('tenant_id', $this->tenantId)->find($this->refundId);
            if ($refund?->status === RefundStatus::PENDING && $refund->provider_refund_id !== null) {
                app(RefundReconciliationCheck::class)->reconcileAcknowledgedEvents($refund);
            }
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

    private function discoverAgedDispatches(): void
    {
        $cutoff = now()->subMinutes(10);
        app(RefundRepositoryInterface::class)->agedDispatchesNeedingReview($this->tenantId, $cutoff)
            ->each(function (Refund $refund): void {
                DB::transaction(function () use ($refund): void {
                    DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->firstOrFail();
                    $locked = Refund::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($refund->id);
                    if ($locked === null || $locked->status !== RefundStatus::PENDING) {
                        return;
                    }

                    $refunds = app(RefundService::class);

                    // BE-4: a leg that never reached the provider has nothing
                    // to inquire about — escalate straight away. A dispatched
                    // leg gets a gateway refund inquiry first; a definitive
                    // answer settles or verifies it automatically here.
                    if ($locked->dispatch_started_at === null && $locked->provider_refund_id === null) {
                        $refunds->openReconciliation($locked, $locked->payment, 'refund_dispatch_unknown', 'provider_refund_overdue');

                        return;
                    }

                    if ($refunds->inquirePendingRefund($locked) !== 'unknown') {
                        return;
                    }

                    // Only repeated unknown answers become a human case.
                    $maxAttempts = max(1, (int) config('refund.dispatch_inquiry_max_attempts', 6));
                    if ($refunds->unknownInquiryAttempts($locked) >= $maxAttempts) {
                        $refunds->openReconciliation($locked, $locked->payment, 'refund_dispatch_unknown', 'provider_refund_overdue');
                    }
                }, 3);
            });
    }
}
