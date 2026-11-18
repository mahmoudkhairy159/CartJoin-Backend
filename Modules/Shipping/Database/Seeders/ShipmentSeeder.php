<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Modules\Order\App\Enums\OrderStatusCode;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds one shipment per fulfilment-eligible seeded order (confirmed /
 * processing / shipped / delivered), so the tenant dashboard's shipments
 * surface has data for every tenant — not just the first few.
 *
 * Idempotent by (order_id, carrier, tracking_number). Status is derived from
 * the order status: shipped/delivered orders get DISPATCHED/DELIVERED
 * shipments with tracking and timestamps; earlier stages get PENDING.
 */
class ShipmentSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    /** Maps order status → shipment status + tracking completeness. */
    private const ORDER_STATUS_MAP = [
        'confirmed' => ShipmentStatus::PENDING,
        'processing' => ShipmentStatus::PACKED,
        'shipped' => ShipmentStatus::DISPATCHED,
        'delivered' => ShipmentStatus::DELIVERED,
    ];

    private const CARRIERS = ['Bosta', 'Aramex Egypt', 'Mylerz', 'J&T Express Egypt'];

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('ShipmentSeeder: no tenants.');

            return;
        }

        $created = 0;
        $skipped = 0;

        foreach ($tenants as $tenant) {
            $methodId = ShippingMethod::query()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->value('id');

            $orders = \Modules\Order\App\Models\Order::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', array_map(static fn ($name) => OrderStatusCode::fromWire($name)->value, array_keys(self::ORDER_STATUS_MAP)))
                ->whereNull('vendor_id')
                ->orderBy('id')
                ->get(['id', 'tenant_id', 'status', 'created_at']);

            foreach ($orders as $order) {
                $status = self::ORDER_STATUS_MAP[$order->status->value];
                $carrier = self::CARRIERS[$order->id % count(self::CARRIERS)];
                $tracking = sprintf('EG-%s-%06d', strtoupper(substr($carrier, 0, 2)), $order->id);

                $exists = Shipment::query()
                    ->where('order_id', $order->id)
                    ->where('carrier', $carrier)
                    ->where('tracking_number', $tracking)
                    ->exists();

                if ($exists) {
                    ++$skipped;

                    continue;
                }

                $shippedAt = in_array($status, [ShipmentStatus::DISPATCHED, ShipmentStatus::DELIVERED], true)
                    ? ($order->created_at?->copy()->addDays(2) ?? Carbon::now('UTC'))
                    : null;

                Shipment::create([
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'vendor_id' => $order->vendor_id,
                    'status' => $status->value,
                    'carrier' => $carrier,
                    'tracking_number' => $tracking,
                    'tracking_url' => sprintf('https://track.example-eg.com/%s', $tracking),
                    'shipping_method_id' => $methodId,
                    'shipped_at' => $shippedAt,
                    'delivered_at' => $status === ShipmentStatus::DELIVERED
                        ? ($order->created_at?->copy()->addDays(5) ?? Carbon::now('UTC'))
                        : null,
                ]);

                ++$created;
            }
        }

        $this->seedStatistics('ShipmentSeeder', [
            'Tenants covered' => $tenants->count(),
            'Shipments created' => $created,
            'Shipments skipped (already present)' => $skipped,
            'Rows in shipments' => Shipment::count(),
        ]);
    }
}
