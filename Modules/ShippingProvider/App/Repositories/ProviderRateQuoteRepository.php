<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Enums\BostaStatementEntryType;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;

class ProviderRateQuoteRepository extends CustomBaseRepository
{
    public function lockShipment(int $tenantId, int $shipmentId): void
    {
        Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
    }

    public function shipmentCostQuotes(int $tenantId, int $shipmentId): Collection
    {
        return ProviderRateQuote::query()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)
            ->with(['currency:id,code', 'provider:id,name,code'])->orderByDesc('id')->limit(50)->get();
    }

    public function bostaStatementTotals(int $tenantId, int $shipmentId): Collection
    {
        return DB::table('bosta_statement_allocations as allocation')
            ->join('bosta_statement_entries as entry', function ($join): void {
                $join->on('entry.id', '=', 'allocation.entry_id')->on('entry.tenant_id', '=', 'allocation.tenant_id')
                    ->on('entry.binding_id', '=', 'allocation.binding_id');
            })
            ->where('allocation.tenant_id', $tenantId)->where('allocation.shipment_id', $shipmentId)
            ->whereIn('entry.type', [BostaStatementEntryType::FEE->value, BostaStatementEntryType::ADJUSTMENT->value])
            ->groupBy('entry.currency', 'entry.type')->orderBy('entry.currency')->orderBy('entry.type')
            ->get(['entry.currency', 'entry.type', DB::raw('SUM(entry.amount) AS amount')]);
    }

    public function shipmentForCosts(int $tenantId, int $shipmentId): Shipment
    {
        return Shipment::query()->where('tenant_id', $tenantId)->with('order:id,tenant_id,shipping_total,coupon_shipping_discount,shipping_selection,replacement_for_return_id')
            ->whereKey($shipmentId)->firstOrFail();
    }

    public function model(): string
    {
        return ProviderRateQuote::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
