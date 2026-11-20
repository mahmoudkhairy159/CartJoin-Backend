<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Refund\App\Contracts\SettledRefundLinesRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\RefundSettlementEvidenceException;
use Modules\Refund\App\Models\RefundItem;

final class SettledRefundLinesRepository extends CustomBaseRepository implements SettledRefundLinesRepositoryInterface
{
    public function model(): string
    {
        return RefundItem::class;
    }

    private function owned(int $tenantId, int $vendorId, int $currencyId, bool $allowLegacyOwner = false): Builder
    {
        return DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id'))
            ->where('r.tenant_id', $tenantId)
            ->where(function (Builder $query) use ($vendorId, $allowLegacyOwner): void {
                $query->where('oi.vendor_id', $vendorId);
                if ($allowLegacyOwner) {
                    $query->orWhere(fn (Builder $legacy) => $legacy->whereNull('oi.vendor_id')
                        ->whereRaw('COALESCE(o.pricing_snapshot_version, 1) < 2')
                        ->where(fn (Builder $orderOwner) => $orderOwner->whereNull('o.vendor_id')->orWhere('o.vendor_id', $vendorId)));
                }
            })->where('r.currency_id', $currencyId)->where('r.status', RefundStatus::SUCCEEDED->value);
    }

    private function effective(): string
    {
        return 'COALESCE(r.settled_at, (SELECT MIN(h.created_at) FROM refund_status_history h WHERE h.refund_id = r.id AND h.tenant_id = r.tenant_id AND h.to_status = '.RefundStatus::SUCCEEDED->value.'))';
    }

    private function inWindow(Builder $query, string $from, string $to): Builder
    {
        return $query->where(fn (Builder $window) => $window
            ->where(fn (Builder $settled) => $settled->where('r.settled_at', '>=', $from)->where('r.settled_at', '<', $to))
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('r.settled_at')
                ->whereRaw($this->effective().' >= ?', [$from])->whereRaw($this->effective().' < ?', [$to])));
    }

    private function chronological(Builder $query): Builder
    {
        $historySequence = '(SELECT MIN(h.id) FROM refund_status_history h WHERE h.refund_id = r.id'
            .' AND h.tenant_id = r.tenant_id AND h.to_status = '.RefundStatus::SUCCEEDED->value.')';

        // History IDs break ties by success order when producer clocks store
        // whole seconds. Older rows lacking history fall back to line ID.
        return $query->orderByRaw($this->effective())->orderByRaw($historySequence)->orderBy('ri.id');
    }

    public function forVendor(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, ?Builder $posted = null): array
    {
        $owned = $this->owned($tenantId, $vendorId, $currencyId);
        $this->assertTiming($owned);
        $rows = $this->inWindow($owned, $from, $to)
            ->when($posted !== null, fn (Builder $query) => $query->whereNotIn('ri.id', $posted))
            ->orderBy('ri.id')->get(['ri.id', 'ri.refund_id', 'ri.order_item_id', 'ri.amount', 'ri.tax_amount', 'r.order_id', DB::raw($this->effective().' as effective_at')]);

        return $this->map($rows);
    }

    public function forOriginalItems(int $tenantId, int $vendorId, int $currencyId, array $references): array
    {
        if ($references === []) {
            return [];
        }
        $query = $this->owned($tenantId, $vendorId, $currencyId)->where(function ($q) use ($references): void {
            foreach ($references as $ref) {
                $q->orWhere(fn ($pair) => $pair->where('r.id', $ref['refund_id'])->where('ri.order_item_id', $ref['order_item_id']));
            }
        });
        $this->assertTiming($query);

        return $this->map($query->get(['ri.id', 'ri.refund_id', 'ri.order_item_id', 'ri.amount', 'ri.tax_amount', 'r.order_id', DB::raw($this->effective().' as effective_at')]));
    }

    private function map($rows): array
    {
        return $rows->map(function ($row): array {
            $gross = bcadd((string) $row->amount, (string) $row->tax_amount, 2);
            if (bccomp($gross, '0', 2) <= 0) {
                throw RefundSettlementEvidenceException::invalidGross($row);
            }

            return ['id' => (int) $row->id, 'refund_id' => (int) $row->refund_id, 'order_id' => (int) $row->order_id,
                'order_item_id' => (int) $row->order_item_id, 'gross_amount' => $gross,
                'settled_at' => CarbonImmutable::parse($row->effective_at, 'UTC')->format('Y-m-d\TH:i:s.uP')];
        })->all();
    }

    public function forOrderItems(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds): array
    {
        if ($orderItemIds === []) {
            return [];
        }
        $query = $this->owned($tenantId, $vendorId, $currencyId)->whereIn('ri.order_item_id', $orderItemIds);
        $this->assertTiming($query);

        return $this->map($query->get(['ri.id', 'ri.refund_id', 'ri.order_item_id', 'ri.amount', 'ri.tax_amount', 'r.order_id', DB::raw($this->effective().' as effective_at')]));
    }

    public function succeededGrossForItem(int $tenantId, int $orderId, int $orderItemId, int $currencyId): string
    {
        $rows = DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $tenantId)->where('r.order_id', $orderId)->where('ri.order_item_id', $orderItemId)
            ->where('r.currency_id', $currencyId)->where('r.status', RefundStatus::SUCCEEDED->value)->get(['ri.amount', 'ri.tax_amount']);
        $total = '0.00';
        foreach ($rows as $row) {
            $total = bcadd($total, bcadd((string) $row->amount, (string) $row->tax_amount, 2), 2);
        }

        return $total;
    }

    public function forFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): array
    {
        $query = $this->owned($tenantId, $vendorId, $currencyId, allowLegacyOwner: true)
            ->where('r.order_id', $orderId)->where('ri.order_item_id', $orderItemId)
            ->whereRaw('(ri.amount + ri.tax_amount) > 0');
        $this->assertTiming($query);

        return $this->map($this->chronological($query)
            ->get(['ri.id', 'ri.refund_id', 'ri.order_item_id', 'ri.amount', 'ri.tax_amount', 'r.order_id', DB::raw($this->effective().' as effective_at')]));
    }

    public function hasUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds, ?string $from = null, ?string $to = null): bool
    {
        return $this->firstUnprovenOwner($tenantId, $vendorId, $currencyId, $orderItemIds, $from, $to) !== null;
    }

    public function firstUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array|Builder $orderItemIds, ?string $from = null, ?string $to = null): ?array
    {
        if ($orderItemIds === []) {
            return null;
        }
        $query = DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id'))
            ->where('r.tenant_id', $tenantId)->where('r.currency_id', $currencyId)->where('r.status', RefundStatus::SUCCEEDED->value)
            ->whereIn('oi.id', $orderItemIds)->where(fn ($owner) => $owner->whereNull('oi.vendor_id')->orWhere('oi.vendor_id', '!=', $vendorId))->whereRaw('(ri.amount + ri.tax_amount) > 0');
        if ($from !== null) {
            // Unknown succeeded timing cannot establish that this selected original is safe in the window.
            $query->where(fn ($q) => $q->where(fn ($unknown) => $unknown->whereNull('r.settled_at')->whereRaw($this->effective().' IS NULL'))
                ->orWhere(fn ($window) => $this->inWindow($window, $from, $to)));
        }

        $row = $query->orderBy('ri.id')->first(['ri.id', 'ri.order_item_id', 'r.order_id']);

        return $row === null ? null : ['id' => (int) $row->id, 'order_id' => (int) $row->order_id, 'order_item_id' => (int) $row->order_item_id];
    }

    private function assertTiming(Builder $query): void
    {
        $row = (clone $query)->whereNull('r.settled_at')->whereRaw($this->effective().' IS NULL')->orderBy('ri.id')->first(['ri.id', 'ri.order_item_id', 'r.order_id']);
        if ($row !== null) {
            throw RefundSettlementEvidenceException::unprovenTime($row);
        }
    }
}
