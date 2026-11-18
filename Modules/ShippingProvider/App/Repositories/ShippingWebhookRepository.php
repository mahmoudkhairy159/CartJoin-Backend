<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\ShippingWebhookReceipt;
use Prettus\Repository\Eloquent\BaseRepository;

final class ShippingWebhookRepository extends BaseRepository
{
    public function model(): string
    {
        return ShippingWebhookReceipt::class;
    }

    public function provider(string $code): ?ShippingProvider
    {
        return ShippingProvider::query()->where('code', $code)->first();
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function shipment(int $tenantId, int $id): ?Shipment
    {
        $reference = Shipment::query()->where('tenant_id', $tenantId)->whereKey($id)->whereNull('voided_at')->first();
        $order = $reference ? DB::table('orders')->where('tenant_id', $tenantId)->where('id', $reference->order_id)->lockForUpdate()->first() : null;
        if (! $order) {
            return null;
        }

        $shipment = Shipment::query()->where('tenant_id', $tenantId)->where('order_id', $reference->order_id)
            ->whereKey($id)->whereNull('voided_at')->lockForUpdate()->first();
        if (! $shipment || ($shipment->vendor_id === null ? null : (int) $shipment->vendor_id)
            !== ($order->vendor_id === null ? null : (int) $order->vendor_id)) {
            return null;
        }

        return $shipment;
    }

    public function hasProviderLabel(int $tenantId, int $shipmentId, int $providerId): bool
    {
        return DB::table('shipment_labels')->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->where('provider_id', $providerId)->exists();
    }

    public function receipt(int $tenantId, int $providerId, string $key): ?ShippingWebhookReceipt
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('provider_id', $providerId)->where('event_key', $key)->lockForUpdate()->first();
    }

    public function record(Shipment $shipment, int $providerId, string $key, string $hash, array $event): ShippingWebhookReceipt
    {
        $receipt = $this->model->create(['tenant_id' => $shipment->tenant_id, 'shipment_id' => $shipment->id, 'provider_id' => $providerId, 'event_key' => $key, 'payload_hash' => $hash, 'status' => $event['status'], 'occurred_at' => $event['occurred_at']]);
        ShipmentEvent::create(['tenant_id' => $shipment->tenant_id, 'shipment_id' => $shipment->id, ...$event]);
        $changes = [];
        // Retain late exact timestamps even when a more advanced status arrived first.
        if ($event['status'] === ShipmentStatus::DELIVERED->value && $shipment->delivered_at === null
            && ($shipment->shipped_at === null || CarbonImmutable::parse($event['occurred_at'], 'UTC')->greaterThanOrEqualTo($shipment->shipped_at))) {
            $changes['delivered_at'] = $event['occurred_at'];
        }
        if ($event['status'] === ShipmentStatus::DISPATCHED->value && $shipment->shipped_at === null
            && ($shipment->delivered_at === null || CarbonImmutable::parse($event['occurred_at'], 'UTC')->lessThanOrEqualTo($shipment->delivered_at))) {
            $changes['shipped_at'] = $event['occurred_at'];
        }
        if ($event['status'] >= $shipment->status->value) {
            $changes['status'] = $event['status'];
        }
        if ($changes !== []) {
            $shipment->update($changes);
        }

        return $receipt;
    }
}
