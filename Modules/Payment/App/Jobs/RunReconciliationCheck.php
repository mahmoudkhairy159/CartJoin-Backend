<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Payment\App\Reconciliation\CaseCheck;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\CaseRepository;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Reconciliation\ReconciliationEventType;
use Modules\Payment\App\Services\PaymentReconciliationCheck;
use Modules\Refund\App\Services\RefundReconciliationCheck;

final class RunReconciliationCheck implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $tenantId, public readonly string $area, public readonly int $caseId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(CaseRepository $repository, CaseLedger $ledger): void
    {
        $claim = $this->claim($repository);
        if ($claim === null) {
            return;
        }
        [$case, $command, $evidence] = $claim;
        try {
            $result = $this->runCheck($case, $command, $evidence);
        } catch (\Throwable $error) {
            Log::warning('Reconciliation check will be retried.', [
                'tenant_id' => $this->tenantId, 'area' => $this->area, 'case_id' => $this->caseId, 'error_type' => $error::class,
            ]);
            $result = new CaseCheckResult('checking', 'check_interrupted');
        }
        $ledger->finish($case, $result, $case->revision);
    }

    /**
     * Persist the lease before the case handler is allowed to contact a read adapter.
     *
     * @return array{ReconciliationCase, ReconciliationEventType, array}|null
     */
    private function claim(CaseRepository $repository): ?array
    {
        return DB::transaction(function () use ($repository): ?array {
            $repository->lockTenant($this->tenantId);
            $case = $repository->cases($this->area)->where('tenant_id', $this->tenantId)->lockForUpdate()->find($this->caseId);
            if ($case === null || $case->state !== 'checking' || $case->due_at?->isFuture() || $case->lease_until?->isFuture()) {
                return null;
            }
            $command = $repository->events($case)->whereIn('type', [
                ReconciliationEventType::CHECK_REQUESTED->value,
                ReconciliationEventType::EVIDENCE_SUBMITTED->value,
                ReconciliationEventType::REPLACEMENT_REQUESTED->value,
            ])->latest('id')->first();
            if ($command === null) {
                return null;
            }

            $input = json_decode($command->context, true, flags: JSON_THROW_ON_ERROR);
            $case->update(['lease_token' => (string) Str::uuid(), 'lease_until' => now()->addMinutes(3)]);

            return [$case, ReconciliationEventType::from((int) $command->type), $input['evidence']];
        }, 3);
    }

    private function runCheck(ReconciliationCase $case, ReconciliationEventType $command, array $evidence): CaseCheckResult
    {
        if ($command === ReconciliationEventType::REPLACEMENT_REQUESTED && $this->area === 'refund') {
            return app(RefundReconciliationCheck::class)->replace($case);
        }
        /** @var CaseCheck $handler */
        $handler = match ($this->area) {
            'payment' => app(PaymentReconciliationCheck::class),
            'refund' => app(RefundReconciliationCheck::class),
        };

        return $handler->check($case, $evidence['event_id'] ?? null, $evidence['reference'] ?? null);
    }
}
