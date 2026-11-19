<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Refund\App\Contracts\SettledRefundLinesRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\RefundItem;

final class SettledRefundLinesRepository extends CustomBaseRepository implements SettledRefundLinesRepositoryInterface
{
    public function model(): string
    {
        return RefundItem::class;
    }

    private function owned(int $tenantId, int $vendorId, int $currencyId): Builder
    {
        return DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id'))
            ->where('r.tenant_id', $tenantId)->where('oi.vendor_id', $vendorId)->where('r.currency_id', $currencyId)->where('r.status', RefundStatus::SUCCEEDED->value);
    }

    private function effective(): string
    {
        return 'COALESCE(r.settled_at, (SELECT MIN(h.created_at) FROM refund_status_history h WHERE h.refund_id = r.id AND h.tenant_id = r.tenant_id AND h.to_status = '.RefundStatus::SUCCEEDED->value.'))';
    }

    public function forVendor(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        $owned = $this->owned($tenantId, $vendorId, $currencyId);
        if ((clone $owned)->whereRaw($this->effective().' IS NULL')->exists()) {
            throw new \DomainException('A succeeded original refund has no proven settlement time; review is required.');
        }
        $rows = $owned->whereRaw($this->effective().' >= ?', [$from])->whereRaw($this->effective().' < ?', [$to])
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
        if ((clone $query)->whereRaw($this->effective().' IS NULL')->exists()) {
            throw new \DomainException('Original succeeded refund timing is unproven.');
        }

        return $this->map($query->get(['ri.id', 'ri.refund_id', 'ri.order_item_id', 'ri.amount', 'ri.tax_amount', 'r.order_id', DB::raw($this->effective().' as effective_at')]));
    }

    private function map($rows): array
    {
        return $rows->map(function ($row): array {
            $gross = bcadd((string) $row->amount, (string) $row->tax_amount, 2);
            if (bccomp($gross, '0', 2) <= 0) {
                throw new \DomainException('A settled refund line must have positive gross.');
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
        if ((clone $query)->whereRaw($this->effective().' IS NULL')->exists()) {
            throw new \DomainException('Original succeeded refund timing is unproven.');
        }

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

    public function hasUnprovenOwner(int $tenantId, int $vendorId, int $currencyId, array $orderItemIds, ?string $from = null, ?string $to = null): bool
    {
        if ($orderItemIds === []) {
            return false;
        }
        $query = DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id'))
            ->where('r.tenant_id', $tenantId)->where('r.currency_id', $currencyId)->where('r.status', RefundStatus::SUCCEEDED->value)
            ->whereIn('oi.id', $orderItemIds)->where(fn ($owner) => $owner->whereNull('oi.vendor_id')->orWhere('oi.vendor_id', '!=', $vendorId))->whereRaw('(ri.amount + ri.tax_amount) > 0');
        if ($from !== null) {
            // Unknown succeeded timing cannot establish that this selected original is safe in the window.
            $query->where(fn ($q) => $q->whereRaw($this->effective().' IS NULL')->orWhere(fn ($window) => $window->whereRaw($this->effective().' >= ?', [$from])->whereRaw($this->effective().' < ?', [$to])));
        }

        return $query->exists();
    }
}
