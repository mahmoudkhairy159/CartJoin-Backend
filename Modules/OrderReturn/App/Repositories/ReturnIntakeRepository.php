<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use Illuminate\Support\Collection;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnIntakeRepositoryInterface;
use Modules\OrderReturn\App\Models\ReturnReceipt;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use RuntimeException;

final class ReturnIntakeRepository implements ReturnIntakeRepositoryInterface
{
    public function hasShipment(ReturnRequest $return): bool
    {
        return $return->shipments()->exists();
    }

    public function hasReceipt(ReturnRequest $return): bool
    {
        return $return->receipts()->where('tenant_id', $return->tenant_id)->exists();
    }

    public function receipt(ReturnRequest $return, string $requestId): ?ReturnReceipt
    {
        return $return->receipts()->where('tenant_id', $return->tenant_id)->where('request_id', $requestId)->first();
    }

    public function recordReceipt(ReturnRequest $return, ?ReturnShipment $shipment, array $attributes): void
    {
        $receipt = $return->receipts()->create([
            'tenant_id' => $return->tenant_id,
            'return_shipment_id' => $shipment?->id,
        ] + $attributes);
        if (! $receipt->exists) {
            throw new RuntimeException('Failed to persist ReturnReceipt.');
        }
        if ($shipment !== null && ! $shipment->update(['received_at' => now()])) {
            throw new RuntimeException('Failed to update ReturnShipment.');
        }
    }

    public function pendingShipments(ReturnRequest $return): Collection
    {
        return $return->shipments()->whereNull('received_at')->whereNull('missing_at')->orderBy('id')->lockForUpdate()->get();
    }

    public function lockShipment(ReturnRequest $return, int $shipmentId): ReturnShipment
    {
        return $return->shipments()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
    }

    public function markMissing(ReturnShipment $shipment, int $actorId, string $reason): void
    {
        if (! $shipment->update(['missing_at' => now(), 'missing_by_id' => $actorId, 'missing_reason' => $reason])) {
            throw new RuntimeException('Failed to update ReturnShipment.');
        }
    }

    public function byAttachmentKey(ReturnRequest $return, string $key): ?ReturnShipment
    {
        return $return->shipments()->where('attachment_key', $key)->first();
    }

    public function byTracking(ReturnRequest $return, string $carrier, string $number): ?ReturnShipment
    {
        return $return->shipments()->where('carrier', $carrier)->where('tracking_number', $number)->orderBy('id')->first();
    }

    public function attach(ReturnRequest $return, array $attributes): ReturnShipment
    {
        $shipment = $return->shipments()->create($attributes);
        if (! $shipment->exists) {
            throw new RuntimeException('Failed to persist ReturnShipment.');
        }

        return $shipment;
    }

    public function confirmedLocations(Order $order, array $variantIds): Collection
    {
        return InventoryReservation::query()->where('tenant_id', $order->tenant_id)
            ->where('referenceable_type', $order->getMorphClass())->where('referenceable_id', $order->id)
            ->whereIn('variant_id', $variantIds)->where('status', InventoryReservationStatus::CONFIRMED)
            ->distinct()->get(['variant_id', 'location_id'])->groupBy('variant_id')
            ->map(fn ($rows) => $rows->pluck('location_id'));
    }

    public function lockActiveLocation(int $tenantId, int $locationId): ?InventoryLocation
    {
        return InventoryLocation::query()->where('tenant_id', $tenantId)
            ->where('is_active', 1)->whereKey($locationId)->lockForUpdate()->first();
    }
}
