<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaTransportInterface;
use Modules\ShippingProvider\App\DTOs\BostaReturnPickupEvidence;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Jobs\ProcessBostaBooking;
use Modules\ShippingProvider\App\Jobs\ProcessBostaReturnPickup;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class BostaCarrierRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'synthetic-bosta-test-webhook-secret';

    private const string TRACKING = '001299';

    private Tenant $tenant;

    private TenantAdmin $actor;

    private TenantShippingProvider $binding;

    private Order $order;

    public function test_webhook_checks_headers_before_payload_and_validates_states_by_delivery_type(): void
    {
        $url = '/api/webhooks/shipping-providers/bosta';
        $this->postJson($url, [])->assertUnauthorized();
        $this->postJson($url, [], ['X-CartJoin-Bosta-Authorization' => 'short'])->assertUnauthorized();
        foreach (['RTO' => 24, 'CUSTOMER_RETURN_PICKUP' => 45] as $type => $state) {
            $this->postJson($url, [
                'businessReference' => (string) Str::uuid(),
                '_id' => 'test-delivery', 'trackingNumber' => self::TRACKING,
                'state' => $state, 'timeStamp' => now()->valueOf(), 'type' => $type,
            ], ['X-CartJoin-Bosta-Authorization' => self::SECRET])
                ->assertUnprocessable()->assertJsonValidationErrors('state')->assertJsonPath('statusCode', 422);
        }
        Http::assertNothingSent();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([]);
        $this->tenant = Tenant::factory()->create();
        $this->actor = $this->actorFor($this->tenant, 1);
        $buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $currency = Currency::factory()->create(['code' => 'EGP']);
        $this->order = Order::factory()->delivered()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $buyer->id, 'currency_id' => $currency->id,
        ]);
        $provider = ShippingProvider::create(['code' => 'bosta', 'name' => 'Bosta test fixture', 'status' => 1]);
        $this->binding = TenantShippingProvider::create([
            'tenant_id' => $this->tenant->id, 'provider_id' => $provider->id, 'is_active' => 1,
            'credentials' => ['api_key' => 'fixture-key', 'webhook_secret' => self::SECRET],
        ]);
        config([
            'shippingprovider.bosta.enabled' => false,
            'shippingprovider.bosta.tenants' => (string) $this->tenant->id,
            'shippingprovider.bosta.test_mode' => false,
        ]);
    }

    public function test_disabled_transport_preserves_reads_and_blocks_new_existing_scheduled_and_replayed_work(): void
    {
        $this->actingAs($this->actor, 'tenant-api');
        $this->installTransportFake();
        Storage::fake('local');
        Bus::fake([ProcessBostaBooking::class, ProcessBostaReturnPickup::class]);
        $booked = $this->booking(BostaBookingStatus::BOOKED);
        $retained = $this->booking(BostaBookingStatus::BOOKED);
        $path = 'bosta-waybills/'.$retained->tenant_id.'/'.$retained->reference.'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.7 fixture');
        $retained->update(['label_path' => $path]);
        $queued = $this->booking(BostaBookingStatus::QUEUED);
        $review = $this->booking(BostaBookingStatus::REVIEW);
        $newShipment = $this->shipment();
        $return = $this->returnRequest();
        $pickup = $this->pickup($booked, $return, BostaBookingStatus::REVIEW);
        $reverseQueued = $this->pickup($booked, $this->returnRequest(), BostaBookingStatus::QUEUED);

        $shipmentUrl = '/api/tenant/v1/shipments/'.$retained->shipment_id.'/bosta-booking';
        $this->getJson($shipmentUrl)->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.waybill_available', true);
        $this->get($shipmentUrl.'/waybill')->assertOk()->assertDownload();
        $this->getJson($this->pickupUrl($return))->assertOk()->assertJsonPath('data.operational', false)
            ->assertJsonPath('data.status', 'review')->assertJsonPath('data.has_unresolved_pickup', true);
        $this->postJson($shipmentUrl, ['district_id' => 'fixture-district', 'size' => 'SMALL'])->assertNotFound();
        $this->postJson('/api/tenant/v1/shipments/'.$newShipment->id.'/bosta-booking', [
            'district_id' => 'fixture-district', 'size' => 'SMALL',
        ])->assertNotFound();
        $this->postJson('/api/tenant/v1/shipments/'.$review->shipment_id.'/bosta-booking/recover', ['tracking_number' => self::TRACKING])
            ->assertNotFound();
        $this->postJson($this->pickupUrl($return).'/recover', $this->command())->assertNotFound();
        $this->postJson($this->pickupUrl($this->returnRequest()))->assertConflict();

        foreach ([$booked, $queued, $review] as $row) {
            (new ProcessBostaBooking($row->id))->handle(app(BostaBookingServiceInterface::class));
        }
        app(TenantContextInterface::class)->run($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($reverseQueued): void {
            (new ProcessBostaReturnPickup($this->tenant->id, $reverseQueued->id))->handle(app(BostaReturnPickupServiceInterface::class));
        });
        app(BostaBookingServiceInterface::class)->reconcile();
        app(BostaReturnPickupServiceInterface::class)->reconcile();

        foreach ([[$booked, 'SEND'], [$pickup, 'CUSTOMER_RETURN_PICKUP']] as [$row, $type]) {
            for ($replay = 0; $replay < 2; $replay++) {
                $this->postJson('/api/webhooks/shipping-providers/bosta', [
                    'businessReference' => $row->reference, '_id' => $row->delivery_id,
                    'trackingNumber' => $row->tracking_number, 'state' => 24, 'type' => $type,
                    'timeStamp' => now()->valueOf(),
                ], ['X-CartJoin-Bosta-Authorization' => self::SECRET])->assertNotFound();
            }
        }

        Bus::assertNothingDispatched();
        Http::assertNothingSent();
        self::assertSame(0, (int) $booked->fresh()->label_attempts);
        self::assertSame(BostaBookingStatus::QUEUED, $reverseQueued->fresh()->status);
    }

    public function test_waybill_result_is_discarded_if_the_booking_closes_during_lookup(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        Storage::fake('local');
        $booking = $this->booking(BostaBookingStatus::BOOKED);
        $active = $this->booking(BostaBookingStatus::BOOKED);
        $transport = $this->mock(BostaTransportInterface::class);
        $transport->shouldReceive('waybill')->once()
            ->with((int) $this->tenant->id, false, 'fixture-key', $booking->tracking_number)
            ->andReturnUsing(function () use ($booking): string {
                $booking->update(['status' => BostaBookingStatus::CLOSED]);

                return 'late PDF';
            });
        $transport->shouldReceive('waybill')->once()
            ->with((int) $this->tenant->id, false, 'fixture-key', $active->tracking_number)
            ->andReturn('current PDF');

        $service = app(BostaBookingServiceInterface::class);
        $service->process($booking->id);
        $service->process($active->id);
        $service->process($active->id);
        self::assertSame(BostaBookingStatus::CLOSED, $booking->fresh()->status);
        self::assertNull($booking->fresh()->label_path);
        Storage::disk('local')->assertMissing('bosta-waybills/'.$booking->tenant_id.'/'.$booking->reference.'.pdf');
        self::assertSame('current PDF', Storage::disk('local')->get($active->fresh()->label_path));
        self::assertSame(1, (int) $active->fresh()->label_attempts);
        Http::assertNothingSent();
    }

    public function test_outbound_callback_retains_evidence_without_updating_a_booking_closed_during_lookup(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $booking = $this->booking(BostaBookingStatus::BOOKED);
        $transport = $this->mock(BostaTransportInterface::class);
        $transport->shouldNotReceive('createDelivery', 'waybill', 'returnPickupEvidence');
        $transport->shouldReceive('delivery')->once()
            ->with((int) $this->tenant->id, false, 'fixture-key', $booking->tracking_number)
            ->andReturnUsing(function () use ($booking): array {
                $booking->update(['status' => BostaBookingStatus::CLOSED]);

                return ['_id' => $booking->delivery_id, 'businessReference' => $booking->reference, 'state' => ['code' => 45]];
            });

        $this->postJson('/api/webhooks/shipping-providers/bosta', [
            'businessReference' => $booking->reference, '_id' => $booking->delivery_id, 'trackingNumber' => $booking->tracking_number,
            'state' => 45, 'type' => 'SEND', 'timeStamp' => now()->valueOf(),
        ], ['X-CartJoin-Bosta-Authorization' => self::SECRET])->assertAccepted();

        $this->assertDatabaseHas('bosta_booking_observations', ['bosta_booking_id' => $booking->id, 'carrier_state' => 45]);
        $this->assertDatabaseMissing('shipping_webhook_receipts', ['shipment_id' => $booking->shipment_id]);
        self::assertSame(BostaBookingStatus::CLOSED, $booking->fresh()->status);
        self::assertSame(ShipmentStatus::PENDING, Shipment::findOrFail($booking->shipment_id)->status);
        Http::assertNothingSent();
    }

    #[DataProvider('initialPickupResponses')]
    public function test_initial_pickup_worker_requires_matching_carrier_identity(array $overrides, bool $rotateCredentials, bool $attach): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $return = $this->returnRequest();
        $item = $this->order->items()->create([
            'tenant_id' => $this->tenant->id, 'product_name' => 'Test parcel', 'quantity' => 1,
        ]);
        $return->items()->create(['order_item_id' => $item->id, 'quantity_requested' => 1]);
        $booking = $this->booking(BostaBookingStatus::BOOKED);
        DB::table('bosta_booking_observations')->insert([
            'tenant_id' => $this->tenant->id, 'bosta_booking_id' => $booking->id, 'event_key' => hash('sha256', 'outbound-delivered'),
            'carrier_state' => 45, 'corroborated' => 1, 'occurred_at' => now(),
        ]);
        $pickup = $this->pickup($booking, $return, BostaBookingStatus::QUEUED);
        $delivery = array_replace($this->delivery($pickup), $overrides);
        $pickup->update(['delivery_id' => null, 'tracking_number' => null]);

        $this->mock(EffectiveShippingAddressInterface::class)->shouldReceive('forOrder')
            ->with((int) $this->tenant->id, (int) $this->order->id)->andReturn([
                'country' => 'EG', 'city' => 'Cairo', 'address_line_1' => 'Test address', 'address_line_2' => null,
                'first_name' => 'Fixture', 'last_name' => 'Buyer', 'phone' => '01000000000',
            ]);
        $transport = $this->mock(BostaTransportInterface::class);
        $transport->shouldNotReceive('delivery', 'waybill', 'returnPickupEvidence');
        $transport->shouldReceive('createDelivery')->once()
            ->withArgs(fn (int $tenantId, bool $isTest, string $key, array $payload, string $cod) => $tenantId === (int) $this->tenant->id
                && ! $isTest && $key === 'fixture-key' && $payload['businessReference'] === $pickup->reference && $cod === '0.00')
            ->andReturnUsing(function () use ($delivery, $rotateCredentials): array {
                if ($rotateCredentials) {
                    $this->binding->update(['credentials' => ['api_key' => 'rotated-fixture-key', 'webhook_secret' => self::SECRET]]);
                }

                return $delivery;
            });

        app(TenantContextInterface::class)->run($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($pickup): void {
            (new ProcessBostaReturnPickup($this->tenant->id, $pickup->id))->handle(app(BostaReturnPickupServiceInterface::class));
        });

        $fresh = $pickup->fresh();
        self::assertSame($attach ? BostaBookingStatus::BOOKED : BostaBookingStatus::REVIEW, $fresh->status);
        self::assertSame($attach ? self::TRACKING : null, $fresh->tracking_number);
        self::assertSame($attach ? 1 : 0, $return->shipments()->count());
        self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
        Http::assertNothingSent();
    }

    public static function initialPickupResponses(): array
    {
        return [
            'matching pickup' => [[], false, true],
            'different reference' => [['businessReference' => 'another-pickup'], false, false],
            'different service' => [['type' => ['code' => 10]], false, false],
            'credentials changed during submission' => [[], true, false],
        ];
    }

    public function test_recovery_requires_both_permissions_and_tenant_scope(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $this->installTransportFake();
        $return = $this->returnRequest();
        $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $url = $this->pickupUrl($return).'/recover';

        $this->postJson($url, $this->command())->assertUnauthorized();
        $limited = $this->actorFor($this->tenant, 2);
        $this->actingAs($limited, 'tenant-api')->postJson($url, $this->command())->assertForbidden();
        $other = Tenant::factory()->create();
        $this->actingAs($this->actorFor($other, 1), 'tenant-api')->postJson($url, $this->command())->assertNotFound();
        $this->actingAs($this->actor, 'tenant-api')->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['tracking_number', 'revision']);
    }

    public function test_exact_evidence_attaches_existing_booking_without_receiving_or_refunding_return(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $this->actingAs($this->actor, 'tenant-api');
        $return = $this->returnRequest();
        $pickup = $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $transport = $this->installTransportFake();
        $delivery = $this->delivery($pickup);
        $pickup->update(['delivery_id' => null, 'tracking_number' => null]);
        $transport->shouldReceive('returnPickupEvidence')->once()->with($this->tenant->id, 'fixture-key', self::TRACKING)
            ->andReturn(new BostaReturnPickupEvidence($delivery));
        $url = $this->pickupUrl($return);

        $this->getJson($url)->assertOk()->assertJsonPath('data.can_recover', true)->assertJsonPath('data.revision', 1);
        $this->postJson($url.'/recover', $this->command())->assertOk()->assertJsonPath('data.status', 'booked')
            ->assertJsonPath('data.tracking_number', self::TRACKING)->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.has_unresolved_pickup', false)->assertJsonPath('data.manual_allowed', false);
        $this->postJson($url.'/recover', $this->command())->assertConflict();
        $this->postJson($url)->assertAccepted()->assertJsonPath('data.status', 'booked');

        self::assertSame(1, $return->shipments()->count());
        self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
        self::assertNull($return->fresh()->received_at);
        self::assertNull($return->fresh()->refund_method);
        $this->assertDatabaseCount('refunds', 0);
    }

    #[DataProvider('ambiguousDeliveries')]
    public function test_ambiguous_evidence_preserves_the_hold(array $changes): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $this->actingAs($this->actor, 'tenant-api');
        $return = $this->returnRequest();
        $pickup = $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $transport = $this->installTransportFake();
        $lookup = $transport->shouldReceive('returnPickupEvidence')->once();
        if ($changes === []) {
            $lookup->andThrow(new RuntimeException('The provider lookup returned 404.'));
        } else {
            $lookup->andReturn(new BostaReturnPickupEvidence(array_replace($this->delivery($pickup), $changes)));
        }
        $url = $this->pickupUrl($return);
        $this->postJson($url.'/recover', $this->command())->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'review')
            ->assertJsonPath('data.has_unresolved_pickup', true)->assertJsonPath('data.manual_allowed', false);
        $this->postJson($url)->assertAccepted()->assertJsonPath('data.status', 'review');
        self::assertSame(0, $return->shipments()->count());
        self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
    }

    public static function ambiguousDeliveries(): array
    {
        return [
            'different provider delivery ID' => [['_id' => 'some-other-delivery']],
            'different reference' => [['businessReference' => 'another-reference']],
            'different tracking number' => [['trackingNumber' => '1299']],
            'outbound service' => [['type' => 10]],
            'generic carrier cancellation' => [['state' => ['code' => 48]]],
            'unconfirmed lookup failure' => [[]],
        ];
    }

    public function test_recovery_rechecks_the_revision_after_lookup_before_attaching(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $this->actingAs($this->actor, 'tenant-api');
        $return = $this->returnRequest();
        $pickup = $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $this->installTransportFake()->shouldReceive('returnPickupEvidence')->once()->andReturnUsing(function () use ($pickup) {
            DB::table('bosta_return_pickups')->where('id', $pickup->id)->increment('receipt_revision');

            return new BostaReturnPickupEvidence($this->delivery($pickup));
        });

        $this->postJson($this->pickupUrl($return).'/recover', $this->command())->assertConflict();
        self::assertSame(0, $return->shipments()->count());
        self::assertTrue($pickup->fresh()->hasUnresolvedPickup());
    }

    public function test_only_explicit_verified_pre_pickup_cancellation_releases_the_manual_path(): void
    {
        config(['shippingprovider.bosta.enabled' => true]);
        $this->actingAs($this->actor, 'tenant-api');
        $return = $this->returnRequest();
        $pickup = $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $delivery = array_replace($this->delivery($pickup), ['state' => ['code' => 48]]);
        $this->installTransportFake()->shouldReceive('returnPickupEvidence')->once()
            ->andReturn(new BostaReturnPickupEvidence($delivery, manualReleaseConfirmed: true));

        $url = $this->pickupUrl($return);
        $this->postJson($url.'/recover', $this->command())->assertOk()->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.manual_allowed', true)->assertJsonPath('data.has_unresolved_pickup', false);
        $this->postJson($url.'/recover', $this->command())->assertConflict();
        $this->postJson($url)->assertAccepted()->assertJsonPath('data.status', 'closed');
        self::assertSame(0, $return->shipments()->count());
        self::assertSame(ReturnStatus::APPROVED, $return->fresh()->status);
        self::assertNull($return->fresh()->received_at);
        $this->assertDatabaseCount('refunds', 0);
        $shipment = app(ReturnServiceInterface::class)->attachShipment($return->fresh(), ['carrier' => 'Manual', 'tracking_number' => 'MANUAL-1']);
        self::assertSame('MANUAL-1', $shipment->tracking_number);
    }

    public function test_unresolved_review_blocks_the_existing_manual_shipment_path(): void
    {
        $return = $this->returnRequest();
        $this->pickup($this->booking(BostaBookingStatus::BOOKED), $return);
        $this->expectException(ReturnIneligibleException::class);

        app(ReturnServiceInterface::class)->attachShipment($return, ['carrier' => 'Manual', 'tracking_number' => 'MANUAL-1']);
    }

    private function actorFor(Tenant $tenant, int $permissionType): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => $permissionType]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }

    private function installTransportFake(): BostaTransportInterface
    {
        $transport = $this->mock(BostaTransportInterface::class);
        $transport->shouldNotReceive('createDelivery', 'waybill', 'delivery');

        return $transport;
    }

    private function command(): array
    {
        return ['tracking_number' => self::TRACKING, 'revision' => 1];
    }

    private function pickupUrl(ReturnRequest $return): string
    {
        return '/api/tenant/v1/returns/'.$return->id.'/bosta-pickup';
    }

    private function returnRequest(): ReturnRequest
    {
        return ReturnRequest::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id, 'user_id' => $this->order->user_id,
            'status' => ReturnStatus::APPROVED, 'return_number' => (string) Str::uuid(),
        ]);
    }

    private function shipment(): Shipment
    {
        return Shipment::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $this->order->id, 'status' => ShipmentStatus::PENDING,
        ]);
    }

    private function booking(BostaBookingStatus $status): BostaBooking
    {
        $shipment = $this->shipment();

        return BostaBooking::create([
            'tenant_id' => $this->tenant->id, 'shipment_id' => $shipment->id, 'provider_id' => $this->binding->provider_id,
            'binding_id' => $this->binding->id, 'actor_id' => $this->actor->id, 'reference' => (string) Str::uuid(),
            'district_id' => 'fixture-district', 'parcel_size' => 'SMALL', 'seal_fingerprint' => str_repeat('a', 64),
            'cod_due' => '0.00', 'status' => $status, 'is_test' => false,
            'delivery_id' => 'outbound-'.$shipment->id, 'tracking_number' => 'TRACK-'.$shipment->id,
        ]);
    }

    private function pickup(BostaBooking $booking, ReturnRequest $return, BostaBookingStatus $status = BostaBookingStatus::REVIEW): BostaReturnPickup
    {
        return BostaReturnPickup::create([
            'tenant_id' => $this->tenant->id, 'return_id' => $return->id, 'order_id' => $return->order_id,
            'outbound_booking_id' => $booking->id, 'binding_id' => $this->binding->id, 'actor_id' => $this->actor->id,
            'reference' => (string) Str::uuid(), 'status' => $status,
            'submitted_at' => $status === BostaBookingStatus::QUEUED ? null : now(),
            'delivery_id' => 'reverse-'.$return->id, 'tracking_number' => self::TRACKING,
        ]);
    }

    private function delivery(BostaReturnPickup $pickup): array
    {
        return ['_id' => $pickup->delivery_id, 'businessReference' => $pickup->reference, 'trackingNumber' => self::TRACKING,
            'type' => ['code' => 25], 'state' => ['code' => 24]];
    }
}
