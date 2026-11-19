<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\Shipping\App\Models\ShipmentItemAllocation;
use Prettus\Repository\Eloquent\BaseRepository;

final class FulfillmentAssessmentRepository extends BaseRepository implements FulfillmentAssessmentRepositoryInterface
{
    public function model(): string
    {
        return ShipmentFulfillmentManifest::class;
    }

    public function lockedInput(int $tenantId, int $orderId): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Fulfillment assessment requires retained store/order locks.');
        }
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
        $order = Order::query()->where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
        $manifest = ShipmentFulfillmentManifest::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
        $parcels = Shipment::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
        $items = OrderItem::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
        $rows = ShipmentItemAllocation::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->orderBy('shipment_id')->orderBy('order_item_id')->lockForUpdate()->get();
        $evidence = ShipmentFulfillmentEvidence::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->orderBy('id')->get();
        $custody = $evidence->contains(fn ($observation) => ! $observation->is_test
            && $observation->status->value >= ShipmentStatus::DISPATCHED->value);
        $sealedLines = $custody ? collect($manifest?->sealed_snapshot['items'] ?? [])->keyBy('id') : collect();
        $snapshot = ['tenant_id' => $tenantId, 'order_id' => $orderId,
            'ordered_at' => ($order->placed_at ?? $order->created_at)?->utc()->toDateTimeString(),
            'vendor_id' => $order->vendor_id === null ? null : (int) $order->vendor_id,
            'items' => $items->map(function ($item) use ($sealedLines): array {
                $refunded = (int) $item->refunded_qty;
                $sealedRefunded = $sealedLines->get((int) $item->id)['refunded_quantity'] ?? null;
                // Refunds issued after custody do not erase packed obligations.
                if (is_int($sealedRefunded) && $sealedRefunded <= $refunded) {
                    $refunded = $sealedRefunded;
                }

                return ['id' => (int) $item->id, 'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
                    'quantity' => (int) $item->quantity, 'refunded_quantity' => $refunded,
                    'required_quantity' => max(0, (int) $item->quantity - $refunded)];
            })->all(),
            'parcels' => $parcels->map(fn ($parcel) => ['id' => (int) $parcel->id,
                'vendor_id' => $parcel->vendor_id === null ? null : (int) $parcel->vendor_id,
                'voided_at' => $parcel->getRawOriginal('voided_at')])->all(),
            'allocations' => $rows->map(fn ($row) => ['shipment_id' => (int) $row->shipment_id,
                'order_item_id' => (int) $row->order_item_id, 'quantity' => (int) $row->quantity])->all()];

        return ['snapshot' => $snapshot, 'order_status' => $order->status->value, 'manifest' => $manifest === null ? [] : [
            'id' => (int) $manifest->id, 'tenant_id' => $tenantId, 'order_id' => $orderId,
            'status' => $manifest->status->value, 'revision' => $manifest->revision,
            'sealed_revision' => $manifest->sealed_revision, 'sealed_snapshot' => $manifest->sealed_snapshot,
            'sealed_at' => $manifest->sealed_at?->utc()->toDateTimeString(),
            'sealed_fingerprint' => $manifest->sealed_fingerprint],
            'evidence' => $evidence->map(fn ($row) => ['id' => (int) $row->id,
                'tenant_id' => (int) $row->tenant_id, 'order_id' => (int) $row->order_id, 'shipment_id' => (int) $row->shipment_id,
                'status' => $row->status->value, 'source' => $row->source->value, 'is_test' => $row->is_test,
                'payload_hash' => $row->payload_hash, 'occurred_at' => $row->occurred_at?->utc()->toDateTimeString(),
                'actor_type' => $row->actor_type?->value, 'actor_id' => $row->actor_id === null ? null : (int) $row->actor_id,
                'explanation' => $row->explanation])->all()];
    }
}
