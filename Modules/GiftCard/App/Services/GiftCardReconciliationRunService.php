<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Jobs\ReconcileGiftCardsJob;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;

final readonly class GiftCardReconciliationRunService
{
    public function __construct(
        private GiftCardOperationsRepository $repository,
        private GiftCardReconciliationService $evidence,
        private GiftCardLiabilityService $liability,
        private GiftCardCaseService $cases,
    ) {}

    public function queue(int $tenantId, Model $actor, string $idempotencyKey): GiftCardReconciliationRun
    {
        $run = $this->getOrCreate($tenantId, 'manual:'.hash('sha256', $actor::class.'|'.$actor->getKey().'|'.$idempotencyKey), $actor);
        if ($run->status === GiftCardWorkStatus::QUEUED) {
            ReconcileGiftCardsJob::dispatch($tenantId, $run->public_id)->afterCommit();
        }

        return $run;
    }

    public function scheduled(int $tenantId, string $date): GiftCardReconciliationRun
    {
        return $this->getOrCreate($tenantId, 'daily:'.$date);
    }

    private function getOrCreate(int $tenantId, string $key, ?Model $actor = null): GiftCardReconciliationRun
    {
        return $this->repository->runs($tenantId)->firstOrCreate([
            'tenant_id' => $tenantId,
            'operation_key' => $key,
        ], [
            'public_id' => (string) Str::uuid(),
            'status' => GiftCardWorkStatus::QUEUED->value,
            'as_of' => now(),
            'requested_by_id' => $actor?->getKey(),
            'requested_by_type' => $actor === null ? null : ($actor instanceof Admin ? 'admin' : 'tenant_admin'),
        ]);
    }

    public function run(int $tenantId, string $publicId): void
    {
        $run = $this->repository->runs($tenantId)->where('public_id', $publicId)->firstOrFail();
        if (in_array($run->status, [GiftCardWorkStatus::SUCCEEDED, GiftCardWorkStatus::FAILED], true)) {
            return;
        }
        $now = now();
        $run->update([
            'status' => GiftCardWorkStatus::RUNNING,
            'attempts' => $run->attempts + 1,
            'as_of' => $now,
            'started_at' => $run->started_at ?? $now,
        ]);

        DB::transaction(function () use ($tenantId, $run): void {
            $cardsChecked = $this->evidence->countCards($tenantId);
            $count = 0;
            foreach ($this->evidence->observations($tenantId) as $finding) {
                $case = $this->cases->detect($tenantId, GiftCardCaseKind::RECONCILIATION, GiftCardCaseSeverity::HIGH, $finding, $run);
                DB::table('gift_card_reconciliation_findings')->insert([
                    'tenant_id' => $tenantId,
                    'run_id' => $run->id,
                    'case_id' => $case->id,
                    'snapshot' => json_encode([
                        'case_public_id' => $case->public_id,
                        'rule' => $finding['rule'],
                        'expected_amount' => $finding['expected'],
                        'actual_amount' => $finding['actual'],
                        'evidence' => $finding['evidence'],
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $count++;
            }
            $run->update([
                'status' => GiftCardWorkStatus::SUCCEEDED,
                'cards_checked' => $cardsChecked,
                'finding_count' => $count,
                'liability' => $this->liability->dailyRollForward($tenantId, $run->as_of),
                'finished_at' => now(),
            ]);
        }, 3);
    }

    public function recoverQueued(int $tenantId): void
    {
        $this->repository->runs($tenantId)->where('status', GiftCardWorkStatus::QUEUED->value)
            ->where('created_at', '<=', now()->subMinutes(5))->select('id', 'public_id')
            ->chunkById(100, function ($runs) use ($tenantId): void {
                foreach ($runs as $run) {
                    ReconcileGiftCardsJob::dispatch($tenantId, $run->public_id);
                }
            });
    }

    public function markFailed(int $tenantId, string $publicId): void
    {
        $this->repository->runs($tenantId)->where('public_id', $publicId)->where('status', '!=', GiftCardWorkStatus::SUCCEEDED->value)
            ->update(['status' => GiftCardWorkStatus::FAILED->value, 'finished_at' => now()]);
    }
}
