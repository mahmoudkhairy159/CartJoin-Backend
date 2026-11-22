<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Payment\App\Reconciliation\CaseRepository;
use Modules\Payment\App\Reconciliation\ReconciliationState;

final class SweepReconciliationChecks implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly string $area)
    {
        $this->onQueue('maintenance');
    }

    public function handle(CaseRepository $repository): void
    {
        $repository->cases($this->area)->where('tenant_id', $this->tenantId)
            ->where('state', ReconciliationState::CHECKING->value)
            ->where('due_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('lease_until')->orWhere('lease_until', '<=', now()))
            ->orderBy('due_at')->orderBy('id')->limit(50)->pluck('id')
            ->each(fn ($id) => RunReconciliationCheck::dispatch($this->tenantId, $this->area, (int) $id));
    }
}
