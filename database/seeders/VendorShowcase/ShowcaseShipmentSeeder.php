<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Models\Vendor;

/**
 * Vendor fulfillment layer of the "vendor showcase" scenario (see
 * `ShowcaseCatalogSeeder` for the anchor tenant/vendor and
 * `ShowcaseOrderSeeder` for the five showcase orders).
 *
 * `Modules\Shipping\Database\Seeders\ShipmentSeeder` explicitly excludes
 * vendor-owned orders (`whereNull('vendor_id')`), and
 * `Modules\ShippingProvider\Database\Seeders\ShippingProviderSeeder` seeds
 * the provider catalog + tenant enablement but never a rate quote or a
 * label. This seeder fills both gaps for the showcase's two
 * fulfillment-eligible vendor orders (`shipped`, `delivered`), mirroring
 * `ShipmentSeeder`'s order-status -> shipment-status map and adding the
 * full event/quote/label chain a real vendor fulfillment leaves behind.
 */
class ShowcaseShipmentSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    /** Mirrors `Modules\Shipping\Database\Seeders\ShipmentSeeder::ORDER_STATUS_MAP`. */
    private const ORDER_STATUS_MAP = [
        'confirmed' => ShipmentStatus::PENDING,
        'processing' => ShipmentStatus::PACKED,
        'shipped' => ShipmentStatus::DISPATCHED,
        'delivered' => ShipmentStatus::DELIVERED,
    ];

    private const CARRIER = 'Bosta';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()
            ->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)
            ->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseShipmentSeeder: anchor tenant/vendor not found.');

            return;
        }

        $orders = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->whereIn('status', [OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value])
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'vendor_id', 'status', 'created_at']);

        if ($orders->isEmpty()) {
            $this->command?->warn('ShowcaseShipmentSeeder: run ShowcaseOrderSeeder first (no shipped/delivered showcase orders found).');

            return;
        }

        $this->ensureProviderEnablement($tenant);

        $providerId = ShippingProvider::query()->where('code', 'bosta')->value('id')
            ?? ShippingProvider::query()->where('code', 'manual')->value('id');
        $currencyId = TenantSetting::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('currency_id')
            ?? Currency::query()->value('id');
        $methodId = ShippingMethod::query()->where('tenant_id', $tenant->id)->orderBy('id')->value('id');

        if ($providerId === null || $currencyId === null) {
            $this->command?->warn('ShowcaseShipmentSeeder: run ShippingProviderSeeder/CurrencySeeder first.');

            return;
        }

        $shipmentsCreated = 0;
        $eventsCreated = 0;
        $quotesCreated = 0;
        $labelsCreated = 0;

        foreach ($orders as $order) {
            $status = self::ORDER_STATUS_MAP[$order->status->value] ?? ShipmentStatus::PENDING;
            $tracking = sprintf('EG-SHOWCASE-%06d', $order->id);
            $createdAt = ($order->created_at ?? Carbon::now('UTC'))->copy();
            $dispatchedAt = $createdAt->copy()->addDays(2);
            $deliveredAt = $createdAt->copy()->addDays(5);

            $shipment = Shipment::withoutGlobalScopes()->updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'order_id' => $order->id,
                    'carrier' => self::CARRIER,
                    'tracking_number' => $tracking,
                ],
                [
                    'vendor_id' => $vendor->id,
                    'status' => $status->value,
                    'tracking_url' => sprintf('https://track.example-eg.com/%s', $tracking),
                    'shipping_method_id' => $methodId,
                    'shipped_at' => $dispatchedAt,
                    'delivered_at' => $status === ShipmentStatus::DELIVERED ? $deliveredAt : null,
                ]
            );
            $shipmentsCreated += $shipment->wasRecentlyCreated ? 1 : 0;

            $timeline = [
                ['status' => ShipmentStatus::PENDING, 'description' => 'Vendor order received for fulfillment.', 'location' => 'Nile Supplies Warehouse, Cairo', 'occurred_at' => $createdAt],
                ['status' => ShipmentStatus::PACKED, 'description' => 'Order picked and packed by vendor.', 'location' => 'Nile Supplies Warehouse, Cairo', 'occurred_at' => $createdAt->copy()->addDay()],
                ['status' => ShipmentStatus::DISPATCHED, 'description' => 'Handed off to Bosta for delivery.', 'location' => 'Bosta Cairo Hub', 'occurred_at' => $dispatchedAt],
            ];

            if ($status === ShipmentStatus::DELIVERED) {
                $timeline[] = ['status' => ShipmentStatus::IN_TRANSIT, 'description' => 'Out for delivery.', 'location' => 'Bosta Local Courier', 'occurred_at' => $deliveredAt->copy()->subHours(4)];
                $timeline[] = ['status' => ShipmentStatus::DELIVERED, 'description' => 'Delivered to customer.', 'location' => 'Cairo, Egypt', 'occurred_at' => $deliveredAt];
            }

            foreach ($timeline as $event) {
                $row = ShipmentEvent::withoutGlobalScopes()->firstOrCreate(
                    [
                        'shipment_id' => $shipment->id,
                        'tenant_id' => $tenant->id,
                        'status' => $event['status']->value,
                    ],
                    [
                        'description' => $event['description'],
                        'location' => $event['location'],
                        'occurred_at' => $event['occurred_at'],
                        'created_at' => $event['occurred_at'],
                    ]
                );
                $eventsCreated += $row->wasRecentlyCreated ? 1 : 0;
            }

            $quote = ProviderRateQuote::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'provider_id' => $providerId,
                    'shipment_id' => $shipment->id,
                ],
                [
                    'amount' => '35.00',
                    'currency_id' => $currencyId,
                    'expires_at' => $createdAt->copy()->addDays(3),
                    'metadata' => [
                        'service' => 'standard',
                        'source' => 'showcase',
                        'order_number' => 'SHOWCASE',
                    ],
                ]
            );
            $quotesCreated += $quote->wasRecentlyCreated ? 1 : 0;

            $label = ShipmentLabel::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'shipment_id' => $shipment->id,
                    'provider_id' => $providerId,
                ],
                [
                    'label_path' => sprintf('shipment-labels/showcase-%d.pdf', $shipment->id),
                    'tracking_number' => $tracking,
                ]
            );
            $labelsCreated += $label->wasRecentlyCreated ? 1 : 0;
        }

        $this->seedStatistics('ShowcaseShipmentSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Showcase orders covered' => $orders->count(),
            'Shipments created' => $shipmentsCreated,
            'Shipment events created' => $eventsCreated,
            'Provider rate quotes created' => $quotesCreated,
            'Shipment labels created' => $labelsCreated,
        ]);
    }

    /**
     * `ShippingProviderSeeder` only enables its first 10 tenants
     * (TEN001 == id 6 should already be among them); guarantee it
     * regardless so the showcase never silently no-ops on reorder drift.
     */
    private function ensureProviderEnablement(Tenant $tenant): void
    {
        $providerIds = ShippingProvider::query()->whereIn('code', ['manual', 'bosta'])->pluck('id');

        foreach ($providerIds as $providerId) {
            TenantShippingProvider::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'provider_id' => $providerId,
                ],
                [
                    'credentials' => null,
                    'is_active' => 1,
                    'vendor_label_purchase_enabled' => 1,
                ]
            );
        }
    }
}
