<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Repositories\BostaReturnPickupRepository;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class BostaReturnPickupEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reverse_pickup_requires_corroborated_live_outbound_delivery(): void
    {
        $tenant = Tenant::factory()->create();
        $provider = ShippingProvider::create(['code' => 'bosta', 'name' => 'Bosta evidence fixture', 'status' => 1]);
        $binding = TenantShippingProvider::create([
            'tenant_id' => $tenant->id, 'provider_id' => $provider->id, 'is_active' => 1,
        ]);
        $order = Order::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => null, 'currency_id' => Currency::factory()->create()->id,
        ]);
        $liveBooking = $this->booking($order, $binding, isTest: false);
        $testBooking = $this->booking($order, $binding, isTest: true);
        $pickups = app(BostaReturnPickupRepository::class);

        $this->recordObservation($liveBooking, state: 45, corroborated: false);
        $this->recordObservation($liveBooking, state: 41, corroborated: true);
        $this->recordObservation($testBooking, state: 45, corroborated: true);

        self::assertFalse($pickups->observedOutboundDelivery($liveBooking));
        self::assertFalse($pickups->observedOutboundDelivery($testBooking));

        $this->recordObservation($liveBooking, state: 45, corroborated: true);

        self::assertTrue($pickups->observedOutboundDelivery($liveBooking));
    }

    private function booking(Order $order, TenantShippingProvider $binding, bool $isTest): BostaBooking
    {
        $shipment = Shipment::create([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'status' => ShipmentStatus::PENDING,
        ]);

        return BostaBooking::create([
            'tenant_id' => $order->tenant_id,
            'shipment_id' => $shipment->id,
            'provider_id' => $binding->provider_id,
            'binding_id' => $binding->id,
            'actor_id' => 1,
            'reference' => (string) Str::uuid(),
            'district_id' => 'fixture-district',
            'parcel_size' => 'SMALL',
            'seal_fingerprint' => str_repeat('a', 64),
            'cod_due' => '0.00',
            'status' => BostaBookingStatus::BOOKED,
            'is_test' => $isTest,
        ]);
    }

    private function recordObservation(BostaBooking $booking, int $state, bool $corroborated): void
    {
        DB::table('bosta_booking_observations')->insert([
            'tenant_id' => $booking->tenant_id,
            'bosta_booking_id' => $booking->id,
            'event_key' => hash('sha256', (string) Str::uuid()),
            'carrier_state' => $state,
            'corroborated' => (int) $corroborated,
            'occurred_at' => now(),
        ]);
    }
}
