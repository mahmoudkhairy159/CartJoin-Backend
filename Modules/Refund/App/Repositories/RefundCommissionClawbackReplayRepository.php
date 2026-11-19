<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

final class RefundCommissionClawbackReplayRepository extends CustomBaseRepository implements RefundCommissionClawbackReplayRepositoryInterface
{
    public function model(): string
    {
        return Refund::class;
    }

    private function originalLines(int $tenantId, array $itemIds): Builder
    {
        return DB::table('refund_items as ri')->join('refunds as r', 'r.id', '=', 'ri.refund_id')
            ->join('order_items as oi', fn ($join) => $join->on('oi.id', '=', 'ri.order_item_id')->on('oi.order_id', '=', 'r.order_id')->on('oi.tenant_id', '=', 'r.tenant_id'))
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')
                ->on('o.currency_id', '=', 'r.currency_id'))
            ->where('r.tenant_id', $tenantId)->where('r.status', RefundStatus::SUCCEEDED->value)
            ->where(fn (Builder $orderOwner) => $orderOwner->whereColumn('o.vendor_id', 'oi.vendor_id')
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('o.vendor_id')->whereRaw('COALESCE(o.pricing_snapshot_version, 1) < 2')))
            ->where('oi.vendor_id', '>', 0)->whereIn('oi.id', $itemIds);
    }

    public function page(int $tenantId, array $originalItemIds, int $afterId, ?array $refundIds = null): array
    {
        $eligible = $this->originalLines($tenantId, $originalItemIds)->whereColumn('r.id', 'refunds.id')->selectRaw('1');
        $refunds = Refund::query()->where('tenant_id', $tenantId)->where('status', RefundStatus::SUCCEEDED->value)
            ->where('id', '>', $afterId)->whereExists($eligible)
            ->when($refundIds !== null, fn ($query) => $query->whereIntegerInRaw('id', $refundIds))
            ->orderBy('id')->limit(200)->lockForUpdate()->get();
        foreach ($refunds as $refund) {
            $lineIds = $this->originalLines($tenantId, $originalItemIds)->where('r.id', $refund->id)->pluck('ri.id');
            // The typed Commission handler must preserve this constrained relation.
            $refund->setRelation('items', $refund->items()->whereIn('id', $lineIds)->orderBy('id')->get());
        }

        return $refunds->all();
    }
}
