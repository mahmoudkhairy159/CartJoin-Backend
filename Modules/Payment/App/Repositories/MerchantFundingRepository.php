<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\MerchantFundingRepositoryInterface;
use Modules\Payment\App\Enums\MerchantFundingState;
use Modules\Payment\App\Events\MerchantOrderFundingObserved;
use Modules\Payment\App\Models\MerchantFundingObservation;

final class MerchantFundingRepository extends CustomBaseRepository implements MerchantFundingRepositoryInterface
{
    public function model(): string
    {
        return MerchantFundingObservation::class;
    }

    public function available(): bool
    {
        return Schema::hasTable('merchant_funding_rollout') && Schema::hasTable('merchant_funding_observations') && Schema::hasTable('merchant_funding_observation_orders') && Schema::hasTable('merchant_funding_receipts');
    }

    public function rolloutAt(): ?string
    {
        return $this->available() ? DB::table('merchant_funding_rollout')->where('id', 1)->value('recorded_at') : null;
    }

    public function retain(array $row, array $orderIds, array $settledIds): void
    {
        DB::transaction(function () use ($row, $orderIds, $settledIds): void {
            DB::table('merchant_funding_observations')->insertOrIgnore($row);
            $observation = DB::table('merchant_funding_observations')->where('tenant_id', $row['tenant_id'])->where('event_kind', $row['event_kind'])->where('source_id', $row['source_id'])->lockForUpdate()->first();
            if ($observation === null) {
                return;
            }
            // A replay reuses the frozen decision; it cannot replace the target or child membership.
            if ($observation->fingerprint !== $row['fingerprint']) {
                return;
            }
            foreach (array_chunk(array_values(array_unique($orderIds)), 200) as $chunk) {
                DB::table('merchant_funding_observation_orders')->insertOrIgnore(array_map(fn (int $id): array => ['tenant_id' => $row['tenant_id'], 'observation_id' => $observation->id, 'order_id' => $id], $chunk));
            }
            if ((int) $observation->state !== MerchantFundingState::UNPAID->value) {
                foreach (array_chunk(array_values(array_unique($orderIds)), 200) as $chunk) {
                    DB::afterCommit(fn () => event(new MerchantOrderFundingObserved((int) $row['tenant_id'], $chunk)));
                }
            }
            if ((int) $observation->state !== MerchantFundingState::QUALIFIED->value) {
                return;
            }
            foreach (array_values(array_unique($settledIds)) as $id) {
                DB::table('merchant_funding_receipts')->insertOrIgnore(['tenant_id' => $row['tenant_id'], 'order_id' => $id, 'observation_id' => $observation->id, 'funded_at' => $row['recorded_at'], 'recorded_at' => $row['recorded_at']]);
            }
        });
    }

    public function receiptRows(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        return DB::table('merchant_funding_receipts as r')->join('merchant_funding_observations as o', function ($join): void {
            $join->on('o.id', '=', 'r.observation_id')->on('o.tenant_id', '=', 'r.tenant_id');
        })->where('r.tenant_id', $tenantId)->whereIn('r.order_id', $ids)->where('r.recorded_at', '<', $this->stamp($asOf))->where('o.recorded_at', '<', $this->stamp($asOf))->where('o.state', MerchantFundingState::QUALIFIED->value)->get(['r.*', 'o.invoice_id', 'o.target_order_id'])->keyBy('order_id')->all();
    }

    public function observationPage(int $tenantId, array $ids, CarbonImmutable $asOf, int $after): array
    {
        return DB::table('merchant_funding_observations as o')->where('o.tenant_id', $tenantId)->where('o.id', '>', $after)->where('o.recorded_at', '<', $this->stamp($asOf))->whereExists(function ($q) use ($tenantId, $ids): void {
            $q->selectRaw('1')->from('merchant_funding_observation_orders as b')->whereColumn('b.observation_id', 'o.id')->where('b.tenant_id', $tenantId)->whereIn('b.order_id', $ids);
        })->orderBy('o.id')->limit(200)->get()->map(function ($row) use ($tenantId, $ids): array {
            $children = DB::table('merchant_funding_observation_orders')->where('tenant_id', $tenantId)->where('observation_id', $row->id)->whereIn('order_id', $ids)->pluck('order_id')->map(fn ($id): int => (int) $id)->all();

            return ['id' => (int) $row->id, 'state' => (int) $row->state, 'order_ids' => $children];
        })->all();
    }

    private function stamp(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.u');
    }
}
