<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\ProviderRateQuoteRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaStatementEntryType;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;

class ProviderRateQuoteRepository extends CustomBaseRepository implements ProviderRateQuoteRepositoryInterface
{
    private const DETAIL_RELATIONS = ['provider', 'currency'];

    public function listForTenant(int $tenantId, array $filters): LengthAwarePaginator
    {
        return $this->getAll(
            filters: [...$filters, 'tenantId' => $tenantId],
            with: [...self::DETAIL_RELATIONS, 'shipment:id,tracking_number'],
        )->where('tenant_id', $tenantId)->paginate(15);
    }

    public function createForTenant(int $tenantId, array $data): ProviderRateQuote
    {
        $quote = $this->createOne([...$data, 'tenant_id' => $tenantId]);
        if (! $quote) {
            throw new \RuntimeException(__('basemodule::app.create-failed'));
        }

        return $quote->load(self::DETAIL_RELATIONS);
    }

    public function findOneForTenant(int $tenantId, int $id): ProviderRateQuote
    {
        return $this->tenantQuote($tenantId, $id)->with(self::DETAIL_RELATIONS)->firstOrFail();
    }

    public function deleteForTenant(int $tenantId, int $id): void
    {
        $this->tenantQuote($tenantId, $id)->lockForUpdate()->firstOrFail()->delete();
    }

    private function tenantQuote(int $tenantId, int $id): Builder
    {
        return ProviderRateQuote::query()->where('tenant_id', $tenantId)->whereKey($id);
    }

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
            ->whereIn('entry.type', array_column(BostaStatementEntryType::cases(), 'value'))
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
