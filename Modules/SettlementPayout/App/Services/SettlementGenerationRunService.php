<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementGenerationRunStatus as Status;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\SettlementPayoutException;
use Modules\SettlementPayout\App\Exceptions\SettlementSourceBlockedException;
use Modules\SettlementPayout\App\Exceptions\UnresolvedCommissionCaptureException;
use Modules\SettlementPayout\App\Jobs\CloseSettlementGenerationRun;
use Modules\SettlementPayout\App\Models\SettlementGenerationRun;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;

final readonly class SettlementGenerationRunService implements SettlementGenerationRunServiceInterface
{
    public function __construct(
        private SettlementGenerationRunRepositoryInterface $runs,
        private SettlementRepositoryInterface $settlements,
        private SettlementGenerationServiceInterface $generation,
        private SettlementSettingServiceInterface $settings,
        private VendorWorkspaceReadInterface $vendors,
        private TenantContextInterface $context,
    ) {}

    public function queue(int $tenantId, int $actorId, int $vendorId, int $currencyId, string $from, string $to): SettlementGenerationRun
    {
        abort_unless($this->context->id() === $tenantId && $this->vendors->isApproved($tenantId, $vendorId), 404);
        $period = $this->settings->resolvePeriodForWindow($tenantId, $vendorId, $from, $to, $currencyId);
        $start = CarbonImmutable::parse($period->start, 'UTC')->utc();
        $end = CarbonImmutable::parse($period->end, 'UTC')->utc();
        if ($start->microsecond !== 0 || $end->microsecond !== 0 || ! $end->gt($start) || $end->isFuture()) {
            throw new InvalidSettlementPeriodException;
        }

        return DB::transaction(function () use ($tenantId, $actorId, $vendorId, $currencyId, $period, $start, $end): SettlementGenerationRun {
            $this->settlements->lockTenant($tenantId);
            $from = $start->toDateTimeString();
            $to = $end->toDateTimeString();
            $run = $this->runs->forWindow($tenantId, $vendorId, $currencyId, $from, $to);
            if ($run?->status === Status::COMPLETED) {
                return $run;
            }

            $attempt = [
                'requested_by_id' => $actorId, 'timezone' => $period->timezone, 'status' => Status::QUEUED,
                'revision' => ($run?->revision ?? 0) + 1, 'reason' => null, 'blocking_source' => null, 'finished_at' => null,
            ];
            if ($run === null) {
                $run = $this->runs->createRun([
                    'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'currency_id' => $currencyId,
                    'period_start' => $from, 'period_end' => $to,
                ] + $attempt);
            } else {
                $this->runs->updateRun($run, $attempt);
            }
            $id = (int) $run->id;
            $revision = $run->revision;
            DB::afterCommit(static function () use ($tenantId, $id, $revision): void {
                try {
                    CloseSettlementGenerationRun::dispatch($tenantId, $id, $revision);
                } catch (\Throwable $error) {
                    report($error);
                }
            });

            return $run;
        }, 3);
    }

    public function show(int $tenantId, int $id): SettlementGenerationRun
    {
        abort_unless($this->context->id() === $tenantId, 404);

        return $this->runs->forTenant($tenantId, $id);
    }

    public function run(int $tenantId, int $id, int $revision): void
    {
        DB::transaction(function () use ($tenantId, $id, $revision): void {
            $this->settlements->lockTenant($tenantId);
            $run = $this->runs->forTenant($tenantId, $id);
            if ($run->revision !== $revision || $run->status !== Status::QUEUED) {
                return;
            }
            if (! $this->allowedToGenerate($run)) {
                $this->runs->updateRun($run, ['status' => Status::FAILED, 'reason' => 'access_revoked', 'finished_at' => now()]);

                return;
            }

            try {
                $result = $this->generation->generate(new SettlementGenerationData(
                    $tenantId, (int) $run->vendor_id, (int) $run->currency_id,
                    new SettlementPeriod($run->period_start->toIso8601String(), $run->period_end->toIso8601String(), $run->timezone),
                    scheduled: false,
                ));
                $this->runs->updateRun($run, [
                    'status' => $result->settlement === null ? Status::NO_ACTIVITY : Status::COMPLETED,
                    'settlement_id' => $result->settlement?->id, 'finished_at' => now(),
                ]);
            } catch (SettlementSourceBlockedException|UnresolvedCommissionCaptureException $error) {
                $blocked = $error instanceof SettlementSourceBlockedException ? $error : $error->blocked;
                $this->runs->updateRun($run, [
                    'status' => Status::BLOCKED, 'reason' => $error->errorCode(), 'finished_at' => now(),
                    'blocking_source' => $blocked === null ? null : [
                        'reason' => $blocked->sourceHold->reason, 'source_id' => $blocked->sourceHold->sourceId,
                        'from' => $blocked->from, 'to' => $blocked->to,
                    ],
                ]);
            } catch (SettlementPayoutException $error) {
                $this->runs->updateRun($run, ['status' => Status::FAILED, 'reason' => $error->errorCode(), 'finished_at' => now()]);
            }
        }, 3);
    }

    public function markFailed(int $tenantId, int $id, int $revision): void
    {
        DB::transaction(function () use ($tenantId, $id, $revision): void {
            $this->settlements->lockTenant($tenantId);
            $run = $this->runs->forTenant($tenantId, $id);
            if ($run->revision === $revision && $run->status === Status::QUEUED) {
                $this->runs->updateRun($run, ['status' => Status::FAILED, 'reason' => 'worker_failed', 'finished_at' => now()]);
            }
        }, 3);
    }

    private function allowedToGenerate(SettlementGenerationRun $run): bool
    {
        $actor = Auth::guard('tenant-api')->getProvider()->retrieveById($run->requested_by_id);

        return $actor !== null && (int) $actor->tenant_id === (int) $run->tenant_id
            && (bool) $actor->is_active && ! $actor->blocked && $actor->deleted_by_user_at === null
            && $actor->hasPermission('settlements.create') && $this->vendors->isApproved((int) $run->tenant_id, (int) $run->vendor_id);
    }
}
