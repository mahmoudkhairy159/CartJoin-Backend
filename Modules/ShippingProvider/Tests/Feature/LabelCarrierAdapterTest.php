<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Services\ShipmentLabelService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-048-002 (HIGH) — label creation attempts the carrier adapter first and
 * falls back to manual entry when no named driver is bound or it fails.
 *
 * The adapter path triggers only when a *named* "carrier.{code}" binding
 * exists (resolveCarrierForProvider returns non-null). The default
 * ManualCarrier never triggers it (no named binding for "manual"), so today's
 * manual-upload behavior is preserved exactly — the fallback assertion.
 *
 * Tests are WRITTEN ONLY per the session's standing rule; NOT executed. Each
 * assertion was re-read against ShipmentLabelService::applyCarrierLabel() and
 * resolveCarrierForProvider().
 */
class LabelCarrierAdapterTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private ShippingProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'ADAPTER',
            'email' => 'adapter@example.test',
            'phone' => '+6100000090',
            'is_active' => 1,
        ]);

        $this->provider = ShippingProvider::create([
            'code' => 'live-fake',
            'name' => 'Live Fake Carrier',
            'status' => 1,
            'supports_labels' => 1,
            'supports_tracking' => 1,
        ]);
        TenantShippingProvider::create(['tenant_id' => $this->tenant->id, 'provider_id' => $this->provider->id, 'is_active' => 1]);
    }

    public function test_named_carrier_overrides_request_supplied_fields(): void
    {
        // Bind a named "carrier.live-fake" driver that returns a label with
        // adapter-generated fields.
        $adapterLabel = new ShipmentLabel([
            'label_path' => 'labels/adapter-generated.pdf',
            'tracking_number' => 'ADAPTER-TRK-1',
        ]);

        $this->app->bind('carrier.live-fake', function () use ($adapterLabel) {
            return new class($adapterLabel) implements CarrierInterface
            {
                public function __construct(private readonly ShipmentLabel $label) {}

                public function getRates(int $tenantId, int $providerId, array $address): array
                {
                    return [];
                }

                public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel
                {
                    return $this->label;
                }

                public function verifyWebhookSignature($request, string $rawBody): bool
                {
                    return true;
                }

                public function normalizeTrackingEvent(array $payload): array
                {
                    return ['status' => 1, 'description' => null, 'occurred_at' => now()->toDateTimeString()];
                }
            };
        });

        $shipment = $this->createShipment($this->tenant->id);

        $data = [
            'provider_id' => $this->provider->id,
            // Client-supplied values that the adapter MUST override.
            'label_path' => 'labels/client-supplied.pdf',
            'tracking_number' => 'CLIENT-TRK',
        ];

        $service = $this->app->make(ShipmentLabelService::class);
        $label = $service->createForShipment($this->tenant->id, $shipment->id, $data);

        $this->assertSame('labels/adapter-generated.pdf', $label->label_path);
        $this->assertSame('ADAPTER-TRK-1', $label->tracking_number);
        self::assertTrue($label->relationLoaded('provider'));
        $replayed = $service->createForShipment($this->tenant->id, $shipment->id, $data);
        self::assertSame($label->id, $replayed->id);
        self::assertTrue($replayed->relationLoaded('provider'));
        self::assertSame($this->provider->id, $replayed->provider->id);
    }

    public function test_no_named_binding_falls_back_to_manual_fields(): void
    {
        // No "carrier.live-fake" binding registered — only the default
        // ManualCarrier applies, so the manual path runs and the request-supplied
        // fields are used as-is (today's behavior, unchanged).
        $shipment = $this->createShipment($this->tenant->id);

        $data = [
            'provider_id' => $this->provider->id,
            'label_path' => 'labels/manual.pdf',
            'tracking_number' => 'MANUAL-TRK',
        ];

        $service = $this->app->make(ShipmentLabelService::class);
        $label = $service->createForShipment($this->tenant->id, $shipment->id, $data);

        $this->assertSame('labels/manual.pdf', $label->label_path);
        $this->assertSame('MANUAL-TRK', $label->tracking_number);
        self::assertTrue($label->relationLoaded('provider'));
        self::assertSame($this->provider->id, $label->provider->id);
    }

    public function test_uncertain_adapter_failure_does_not_fabricate_manual_success(): void
    {
        // Named driver that throws — outage fallback must not block recording.
        $this->app->bind('carrier.live-fake', function () {
            return new class implements CarrierInterface
            {
                public function getRates(int $tenantId, int $providerId, array $address): array
                {
                    return [];
                }

                public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel
                {
                    throw new \RuntimeException('carrier timed out');
                }

                public function verifyWebhookSignature($request, string $rawBody): bool
                {
                    return true;
                }

                public function normalizeTrackingEvent(array $payload): array
                {
                    return ['status' => 1, 'description' => null, 'occurred_at' => now()->toDateTimeString()];
                }
            };
        });

        $shipment = $this->createShipment($this->tenant->id);

        $data = [
            'provider_id' => $this->provider->id,
            'label_path' => 'labels/fallback.pdf',
            'tracking_number' => 'FALLBACK-TRK',
        ];

        $service = $this->app->make(ShipmentLabelService::class);
        $this->expectException(ValidationException::class);
        $service->createForShipment($this->tenant->id, $shipment->id, $data);

        // Outage fallback: manual fields used as-is.

    }

    public function test_explicit_manual_provider_records_staff_fields_without_external_booking(): void
    {
        $this->provider->update(['code' => 'manual']);
        $shipment = $this->createShipment((int) $this->tenant->id);
        $label = app(ShipmentLabelService::class)->createForShipment((int) $this->tenant->id, (int) $shipment->id, ['provider_id' => $this->provider->id, 'label_path' => 'labels/staff-manual.pdf', 'tracking_number' => 'MANUAL-123']);
        self::assertSame('labels/staff-manual.pdf', $label->label_path);
        self::assertSame('MANUAL-123', $label->tracking_number);
    }

    private function createShipment(int $tenantId): Shipment
    {
        // A raw insert has to satisfy every NOT NULL column on `orders`
        // (currency_id, payable_total, ...); the factory already does.
        $orderId = (int) Order::factory()->create(['tenant_id' => $tenantId])->id;

        return Shipment::create([
            'tenant_id' => $tenantId,
            'order_id' => $orderId,
            'status' => ShipmentStatus::PENDING,
        ]);
    }
}
