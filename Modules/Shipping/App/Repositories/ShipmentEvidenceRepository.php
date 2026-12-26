<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\ShipmentEvidenceRepositoryInterface;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use Prettus\Repository\Eloquent\BaseRepository;

final class ShipmentEvidenceRepository extends BaseRepository implements ShipmentEvidenceRepositoryInterface
{
    public function model(): string
    {
        return ShipmentFulfillmentEvidence::class;
    }

    public function lockShipment(int $tenantId, int $shipmentId): Shipment
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
        $reference = Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->firstOrFail();
        $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $reference->order_id)->lockForUpdate()->first();
        if (! $order) {
            throw new ModelNotFoundException;
        }
        $shipment = Shipment::query()->where('tenant_id', $tenantId)->where('order_id', $order->id)
            ->whereKey($shipmentId)->whereNull('voided_at')->lockForUpdate()->firstOrFail();
        if (($shipment->vendor_id === null ? null : (int) $shipment->vendor_id)
            !== ($order->vendor_id === null ? null : (int) $order->vendor_id)) {
            throw new ModelNotFoundException;
        }

        return $shipment->setRelation('order', (new Order)->newFromBuilder($order));
    }

    public function findSource(int $tenantId, ShipmentEvidenceSource $source, string $key): ?ShipmentFulfillmentEvidence
    {
        return ShipmentFulfillmentEvidence::query()->where('tenant_id', $tenantId)->where('source', $source->value)
            ->where('source_key', $key)->first();
    }

    public function record(array $attributes): ShipmentFulfillmentEvidence
    {
        $receipt = ShipmentFulfillmentEvidence::create($attributes);
        if (! $receipt->exists) {
            throw new \RuntimeException('Failed to persist ShipmentFulfillmentEvidence.');
        }

        return $receipt;
    }

    public function tenantForVerifiedShipment(Shipment $shipment): Tenant
    {
        return Tenant::withoutActiveScope()->whereKey($shipment->tenant_id)->firstOrFail();
    }

    public function physicalFacts(Shipment $shipment, bool $isTest): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $shipment->tenant_id)
            ->where('order_id', $shipment->order_id)->where('shipment_id', $shipment->id)
            ->where('is_test', (int) $isTest)->where('status', '>=', ShipmentStatus::DISPATCHED->value)
            ->orderByDesc('status')->orderBy('occurred_at')->orderBy('id')
            ->get(['status', 'occurred_at']);
    }
}
