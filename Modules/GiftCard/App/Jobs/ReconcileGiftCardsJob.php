<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Modules\GiftCard\App\Services\GiftCardReconciliationRunService;
use Throwable;

final class ReconcileGiftCardsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 6;

    public int $uniqueFor = 1800;

    public int $timeout = 80;

    public bool $failOnTimeout = true;

    private readonly string $scheduleDate;

    public function __construct(public readonly int $tenantId, public readonly ?string $runId = null)
    {
        $this->scheduleDate = now('UTC')->toDateString();
        $this->onQueue((string) config('giftcard.queues.maintenance', 'maintenance'));
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.($this->runId ?? $this->scheduleDate);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('gift-card-reconciliation:'.$this->tenantId))->releaseAfter(60)->expireAfter(300)];
    }

    public function backoff(): array
    {
        return [30, 60, 120, 240, 480];
    }

    public function handle(GiftCardReconciliationRunService $service): void
    {
        $id = $this->runId ?? $service->scheduled($this->tenantId, $this->scheduleDate)->public_id;
        $service->run($this->tenantId, $id);
    }

    public function failed(?Throwable $exception): void
    {
        $service = app(GiftCardReconciliationRunService::class);
        $id = $this->runId ?? $service->scheduled($this->tenantId, $this->scheduleDate)->public_id;
        $service->markFailed($this->tenantId, $id);
    }
}
