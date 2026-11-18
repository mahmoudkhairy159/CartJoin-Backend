<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerShipmentTrackingPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_is_owned_by_the_global_customer_in_the_independently_resolved_store(): void
    {
        $signupStore = Tenant::factory()->create();
        $purchaseStore = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $signupStore->id]);
        $order = Order::factory()->create(['tenant_id' => $purchaseStore->id, 'user_id' => $buyer->id]);
        $shipment = Shipment::create(['tenant_id' => $purchaseStore->id, 'order_id' => $order->id, 'status' => 6, 'tracking_number' => 'CJ-TEST-PRIVATE']);
        ShipmentEvent::create(['tenant_id' => $purchaseStore->id, 'shipment_id' => $shipment->id, 'status' => 6, 'description' => 'Local test delivery', 'occurred_at' => now()]);

        $this->withToken(Auth::guard('user-api')->login($buyer))->withHeader('X-Tenant-ID', (string) $purchaseStore->id);
        $this->getJson('/api/user/v1/shipments/'.$shipment->id.'/track')->assertOk()
            ->assertJsonPath('data.status', '6')->assertJsonPath('data.events.0.status', '6')
            ->assertJsonPath('data.tracking_number', 'CJ-TEST-PRIVATE');
        $this->withHeader('X-Tenant-ID', (string) $signupStore->id);
        $this->getJson('/api/user/v1/shipments/'.$shipment->id.'/track?tenant_id='.$purchaseStore->id)->assertNotFound();
        $this->getJson('/api/user/v1/shipments/'.$shipment->id.'/tracking')->assertNotFound();
    }

    public function test_another_buyer_in_the_same_store_cannot_read_carrier_tracking(): void
    {
        $store = Tenant::factory()->create();
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $order = Order::factory()->create(['tenant_id' => $store->id, 'user_id' => $owner->id]);
        $shipment = Shipment::create(['tenant_id' => $store->id, 'order_id' => $order->id, 'status' => 1]);
        $this->withToken(Auth::guard('user-api')->login($stranger))->withHeader('X-Tenant-ID', (string) $store->id);
        $this->getJson('/api/user/v1/shipments/'.$shipment->id.'/track')->assertNotFound();
        $this->getJson('/api/user/v1/shipments/'.$shipment->id.'/tracking')->assertNotFound();
    }

    public function test_tracking_requires_customer_authentication(): void
    {
        $store = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $store->id)->getJson('/api/user/v1/shipments/1/track')->assertUnauthorized();
    }
}
