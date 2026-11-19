<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderOperationsReadRepositoryInterface;
use Modules\Order\App\Enums\OrderOperationsActor;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\OrderOperationsPlacement;

final class OrderOperationsReadRepository extends CustomBaseRepository implements OrderOperationsReadRepositoryInterface
{
    public function model(): string
    {
        return OrderOperationsPlacement::class;
    }

    public function placements(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): Builder
    {
        return DB::table('order_operations_placements as p')
            ->when($tenantId !== null, fn ($q) => $q->where('p.tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('p.vendor_id', $vendorId))
            ->where('p.recorded_at', '<', $this->time($asOf));
    }

    public function invoiceBindings(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        return DB::table('order_operations_invoice_bindings')->where('tenant_id', $tenantId)->whereIn('order_id', $ids)
            ->where('recorded_at', '<', $this->time($asOf))->get()->keyBy('order_id')->all();
    }

    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): array
    {
        $rollout = DB::table('order_operations_rollout')->where('id', 1)->value('recorded_at');
        $unknownTime = $this->placements($tenantId, $vendorId, $asOf)->whereNull('p.occurred_at')->count();
        $covered = $rollout !== null && $from->gte(CarbonImmutable::parse($rollout, 'UTC'));

        return ['complete' => $covered && $unknownTime === 0, 'rollout_at' => $this->iso($rollout),
            'unknown_placement_time' => $unknownTime, 'legacy_window_uncovered' => ! $covered,
            'reason' => ! $covered ? 'window_precedes_forward_source' : ($unknownTime > 0 ? 'unknown_placement_time' : null),
            'diagnostic_totals_included' => true];
    }

    public function cancellationCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf): array
    {
        $coverage = $this->coverage($tenantId, $vendorId, $from, $asOf);
        // A legacy order may cancel after rollout. Its absent frozen owner must not
        // disappear from event-date coverage or be attributed to today's vendor.
        $unknown = DB::table('order_operations_lifecycle as f')->where('f.status', OrderStatusCode::CANCELLED->value)
            ->when($tenantId !== null, fn ($q) => $q->where('f.tenant_id', $tenantId))
            ->where('f.recorded_at', '<', $this->time($asOf))->where('f.occurred_at', '>=', $this->time($from))
            ->where('f.occurred_at', '<', $this->time($to))->where('f.occurred_at', '<', $this->time($asOf))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_operations_placements as p')
                ->whereColumn('p.tenant_id', 'f.tenant_id')->whereColumn('p.order_id', 'f.order_id')
                ->where('p.recorded_at', '<', $this->time($asOf)))->distinct()->count('f.order_id');
        if ($unknown > 0) {
            $coverage['complete'] = false;
            $coverage['reason'] = 'cancellation_owner_unproven';
            $coverage['unassigned_scope_events'] = true;
            if ($vendorId === null) {
                $coverage['unknown_population_or_owner'] = $unknown;
            }
        }

        return $coverage;
    }

    public function placed(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $after, int $limit): array
    {
        return $this->placements($tenantId, $vendorId, $asOf)->where('p.order_id', '>', $after)
            ->where('p.occurred_at', '>=', $this->time($from))->where('p.occurred_at', '<', $this->time($to))
            ->where('p.occurred_at', '<', $this->time($asOf))->orderBy('p.order_id')->limit($limit + 1)->get(['p.*'])->all();
    }

    public function cancellation(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $after, int $limit): array
    {
        return $this->placements($tenantId, $vendorId, $asOf)->join('order_operations_lifecycle as c', function ($join): void {
            $join->on('c.tenant_id', '=', 'p.tenant_id')->on('c.order_id', '=', 'p.order_id');
        })->where('c.status', OrderStatusCode::CANCELLED->value)->where('c.id', '>', $after)
            ->where('c.recorded_at', '<', $this->time($asOf))->where('c.occurred_at', '<', $this->time($asOf))
            ->where('c.occurred_at', '>=', $this->time($from))->where('c.occurred_at', '<', $this->time($to))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_operations_lifecycle as earlier')
                ->whereColumn('earlier.tenant_id', 'c.tenant_id')->whereColumn('earlier.order_id', 'c.order_id')
                ->where('earlier.status', OrderStatusCode::CANCELLED->value)->whereColumn('earlier.id', '<', 'c.id')
                ->where('earlier.recorded_at', '<', $this->time($asOf))->where('earlier.occurred_at', '<', $this->time($asOf)))
            ->orderBy('c.id')->limit($limit + 1)->get(['p.*', 'c.id as cursor_id'])->all();
    }

    public function forOrders(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        return $this->placements($tenantId, null, $asOf)->whereIn('p.order_id', $ids)->orderBy('p.order_id')->get(['p.*'])->all();
    }

    public function physicalReceipts(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)->whereIn('order_id', $ids)
            ->where('recorded_at', '<', $this->time($asOf))->orderBy('id')->get()->groupBy('order_id')
            ->map(fn ($rows) => $rows->map(fn ($r): array => [
                'id' => (int) $r->id, 'target_status' => OrderStatusCode::from((int) $r->target_status)->wireName(),
                'manifest_reference' => (int) $r->manifest_reference, 'manifest_revision' => (int) $r->manifest_revision,
                'proof_hash' => $r->proof_hash, 'items_hash' => $r->items_hash,
                'quantity_snapshot' => json_decode($r->quantity_snapshot, true, 512, JSON_THROW_ON_ERROR),
                'event_snapshot' => $r->event_snapshot === null ? [] : json_decode($r->event_snapshot, true, 512, JSON_THROW_ON_ERROR),
                'is_test' => (bool) $r->is_test, 'occurred_at' => $this->iso($r->occurred_at), 'recorded_at' => $this->iso($r->recorded_at),
            ])->all())->all();
    }

    public function lifecycle(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        $rows = collect();
        foreach ($ids as $id) {
            $rows = $rows->concat(DB::table('order_operations_lifecycle')->where('tenant_id', $tenantId)->where('order_id', $id)
                ->where('recorded_at', '<', $this->time($asOf))->orderBy('id')->limit(201)->get());
        }

        return $rows
            ->groupBy('order_id')->map(fn ($facts) => $facts->map(fn ($fact): array => [
                'id' => (int) $fact->id, 'sequence' => (int) $fact->id,
                'status' => OrderStatusCode::from((int) $fact->status)->wireName(),
                'from_status' => $fact->from_status === null ? null : OrderStatusCode::from((int) $fact->from_status)->wireName(),
                'occurred_at' => $this->iso($fact->occurred_at), 'recorded_at' => $this->iso($fact->recorded_at),
                'actor_kind' => OrderOperationsActor::from((int) $fact->actor_kind)->wireName(),
                'source_is_test' => (bool) $fact->is_test,
                'handoff_checked_none' => (bool) $fact->handoff_checked_none,
                'physical_proven' => $fact->fulfillment_receipt_id !== null,
            ])->all())->all();
    }

    public function iso(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601String();
    }

    private function time(CarbonImmutable $value): string
    {
        return $value->utc()->format('Y-m-d H:i:s');
    }
}
