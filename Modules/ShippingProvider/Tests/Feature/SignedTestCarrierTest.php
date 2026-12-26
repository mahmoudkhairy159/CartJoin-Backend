<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\ShippingProvider\App\Carriers\TestCarrier;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\ShippingWebhookReceipt;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SignedTestCarrierTest extends TestCase
{
    use RefreshDatabase;

    private ShippingProvider $provider;

    private string $secret = 'local-test-carrier-secret-not-a-live-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['shippingprovider.test_adapter_enabled' => true]);
        $this->provider = ShippingProvider::create(['code' => 'test', 'name' => 'Test carrier — no live shipping', 'status' => 1, 'supports_labels' => 1, 'supports_tracking' => 1]);
    }

    private function fixture(?string $secret = null): array
    {
        $tenant = Tenant::factory()->create();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'placed_at' => now()->subDay()]);
        $shipment = Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'status' => 1]);
        TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $this->provider->id, 'is_active' => 1, 'credentials' => ['test_webhook_secret' => $secret ?? $this->secret]]);
        ShipmentLabel::create(['tenant_id' => $tenant->id, 'provider_id' => $this->provider->id, 'shipment_id' => $shipment->id, 'tracking_number' => 'TEST-'.$shipment->id, 'label_path' => 'test.pdf']);

        return [$tenant, $shipment];
    }

    private function event(Tenant $tenant, Shipment $shipment, int $status = 6): array
    {
        return ['tenant_id' => $tenant->id, 'shipment_id' => $shipment->id, 'status' => $status, 'description' => 'Signed test carrier event', 'occurred_at' => now()->toDateTimeString()];
    }

    private function send(array $payload, string $id = 'carrier-event-1', ?string $secret = null)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/webhooks/shipping-providers/test', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_ID' => $id, 'HTTP_X_TEST_SIGNATURE' => hash_hmac('sha256', $id."\n".$raw, $secret ?? $this->secret)], $raw);
    }

    public function test_unsigned_manual_callback_cannot_change_shipment(): void
    {
        [$tenant,$shipment] = $this->fixture();
        ShippingProvider::create(['code' => 'manual', 'name' => 'Manual', 'status' => 1]);
        $this->postJson('/api/webhooks/shipping-providers/manual', $this->event($tenant, $shipment), ['X-Webhook-ID' => 'manual-event'])->assertUnauthorized();
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertSame(0, ShipmentEvent::count());
    }

    public function test_verified_replay_is_durable_across_cache_flush_and_never_duplicates_delivery(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $payload = $this->event($tenant, $shipment);
        $this->send($payload)->assertStatus(202);
        Cache::flush();
        $this->send($payload)->assertOk();
        self::assertSame(1, ShipmentEvent::count());
        self::assertSame(1, ShippingWebhookReceipt::count());
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->delivered_at);
        self::assertTrue(ShipmentEvent::firstOrFail()->is_test);
        self::assertSame(1, ShipmentFulfillmentEvidence::count());
        $evidence = ShipmentFulfillmentEvidence::firstOrFail();
        self::assertSame(ShipmentEvidenceSource::AUTHENTICATED_CARRIER, $evidence->source);
        self::assertTrue($evidence->is_test);
        self::assertNull($evidence->actor_id);
        self::assertNull($shipment->fresh()->shipped_at); // Delivery does not invent an earlier handoff time.
    }

    public function test_test_provenance_is_derived_from_the_verified_provider_not_the_body(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $this->send([...$this->event($tenant, $shipment), 'is_test' => false, 'actor_id' => 999])->assertStatus(202);
        $evidence = ShipmentFulfillmentEvidence::firstOrFail();
        self::assertTrue($evidence->is_test);
        self::assertNull($evidence->actor_id);
        self::assertSame((int) $tenant->id, (int) $evidence->tenant_id);
        self::assertSame((int) $shipment->order_id, (int) $evidence->order_id);
    }

    public function test_verified_observation_records_durable_work_once_and_restores_tenant_context(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $event = $this->event($tenant, $shipment);
        $this->send($event, 'durable-projection')->assertStatus(202);
        $request = DB::table('shipment_fulfillment_projection_requests')->where('tenant_id', $tenant->id)
            ->where('order_id', $shipment->order_id)->first();
        self::assertNotNull($request);
        self::assertSame(1, (int) $request->requested_generation);
        self::assertSame(0, (int) $request->processed_generation);
        self::assertNull(app(TenantContextInterface::class)->id());
        $this->send($event, 'durable-projection')->assertOk();
        self::assertSame(1, (int) DB::table('shipment_fulfillment_projection_requests')->where('id', $request->id)->value('requested_generation'));
        self::assertSame(0, DB::table('order_fulfillment_receipts')->count());
    }

    public function test_failed_durable_work_write_rolls_back_carrier_producer_and_evidence(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $requests = \Mockery::mock(FulfillmentProjectionInterface::class);
        $requests->shouldReceive('request')->once()->andThrow(new \RuntimeException('Synthetic durable-work failure.'));
        $this->app->instance(FulfillmentProjectionInterface::class, $requests);
        $this->send($this->event($tenant, $shipment), 'failed-projection-write')->assertStatus(500);
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentEvent::count());
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull(app(TenantContextInterface::class)->id());
    }

    public function test_late_exact_test_dispatch_is_retained_without_updating_live_status(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $delivered = [...$this->event($tenant, $shipment, 6), 'occurred_at' => now()->subMinute()->toDateTimeString()];
        $dispatched = [...$this->event($tenant, $shipment, 4), 'occurred_at' => now()->subHour()->toDateTimeString()];
        $this->send($delivered, 'delivery-first')->assertStatus(202);
        self::assertNull($shipment->fresh()->shipped_at);
        $this->send($dispatched, 'late-dispatch')->assertStatus(202);
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->shipped_at);
        self::assertNull($shipment->fresh()->delivered_at);
        self::assertSame($dispatched['occurred_at'], ShipmentFulfillmentEvidence::where('status', 4)->firstOrFail()->occurred_at->toDateTimeString());
        self::assertSame($delivered['occurred_at'], ShipmentFulfillmentEvidence::where('status', 6)->firstOrFail()->occurred_at->toDateTimeString());
        self::assertSame(2, ShipmentFulfillmentEvidence::count());
    }

    public function test_even_near_future_observations_are_rejected_without_a_receipt(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $this->send([...$this->event($tenant, $shipment), 'occurred_at' => now()->addMinute()->toDateTimeString()])->assertStatus(422);
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
    }

    public function test_missing_relative_or_invalid_calendar_times_do_not_become_exact_handoff_times(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $base = $this->event($tenant, $shipment, 4);
        unset($base['occurred_at']);
        $this->send($base, 'missing-time')->assertStatus(422);
        foreach (['yesterday', '2026-02-30T12:00:00Z', '2026-11-18'] as $index => $time) {
            $this->send([...$base, 'occurred_at' => $time], 'invalid-time-'.$index)->assertStatus(422);
        }
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertNull($shipment->fresh()->shipped_at);
    }

    public function test_a_dispatch_report_after_the_reported_delivery_time_is_retained_but_not_stamped_as_handoff(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $this->send([...$this->event($tenant, $shipment, 6), 'occurred_at' => now()->subHour()->toDateTimeString()], 'delivery-time')->assertStatus(202);
        $this->send([...$this->event($tenant, $shipment, 4), 'occurred_at' => now()->subMinute()->toDateTimeString()], 'contradictory-dispatch')->assertStatus(202);
        self::assertSame(2, ShippingWebhookReceipt::count());
        self::assertSame(1, ShipmentFulfillmentEvidence::count());
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->shipped_at);
    }

    public function test_absolute_timezone_offsets_are_normalized_to_utc_evidence(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $time = CarbonImmutable::now('UTC')->subHour()->startOfSecond();
        $this->send([...$this->event($tenant, $shipment, 4), 'occurred_at' => $time->setTimezone('+02:00')->toIso8601String()])->assertStatus(202);
        self::assertSame($time->toDateTimeString(), ShipmentFulfillmentEvidence::firstOrFail()->occurred_at->utc()->toDateTimeString());
    }

    public function test_voided_parcel_cannot_receive_authenticated_tracking_evidence(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $shipment->forceFill(['voided_at' => now(), 'voided_reason' => 'Synthetic pre-existing invalid parcel.'])->save();
        $this->send($this->event($tenant, $shipment))->assertNotFound();
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertSame(1, $shipment->fresh()->status->value);
    }

    public function test_frozen_seller_mismatch_is_not_found_before_any_callback_write(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $vendor = Vendor::factory()->create();
        $shipment->forceFill(['vendor_id' => $vendor->id])->save();
        $this->send($this->event($tenant, $shipment))->assertNotFound();
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
    }

    public function test_a_vetoed_producer_receipt_stops_tracking_before_observation(): void
    {
        [$tenant, $shipment] = $this->fixture();
        ShippingWebhookReceipt::saving(static fn (): bool => false);
        $this->mock(CarrierObservationInterface::class)->shouldNotReceive('recordCarrier');
        $this->withoutExceptionHandling();
        try {
            $this->send($this->event($tenant, $shipment));
            self::fail('A rejected receipt cannot become a carrier observation.');
        } catch (\RuntimeException $error) {
            self::assertSame('Shipping webhook receipt could not be recorded.', $error->getMessage());
        }
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
    }

    public function test_evidence_write_failure_rolls_back_legacy_tracking_and_producer_receipt(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $port = \Mockery::mock(CarrierObservationInterface::class);
        $port->shouldReceive('recordCarrier')->once()->andThrow(new \RuntimeException('Evidence storage unavailable.'));
        $this->app->instance(CarrierObservationInterface::class, $port);
        $this->withoutExceptionHandling();
        try {
            $this->send($this->event($tenant, $shipment));
            self::fail('The producer transaction must not succeed without durable evidence.');
        } catch (\RuntimeException $error) {
            self::assertSame('Evidence storage unavailable.', $error->getMessage());
        }
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentEvent::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->delivered_at);
    }

    public function test_carrier_evidence_cannot_be_rewritten_or_deleted(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $evidence = ShipmentFulfillmentEvidence::firstOrFail();
        try {
            $evidence->update(['is_test' => false]);
            self::fail('Cannot relabel a test observation as live.');
        } catch (\DomainException) {
            self::assertTrue($evidence->fresh()->is_test);
        }
        $this->expectException(\DomainException::class);
        $evidence->delete();
    }

    public function test_provider_with_tracking_evidence_cannot_be_deleted(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $this->expectException(ValidationException::class);
        app(ShippingProviderServiceInterface::class)->deleteOne((int) $this->provider->id);
    }

    public function test_bad_signature_cannot_poison_a_later_verified_event(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $payload = $this->event($tenant, $shipment);
        $this->send($payload, 'same-event', 'wrong-secret')->assertUnauthorized();
        $this->send($payload, 'same-event')->assertStatus(202);
        self::assertSame(1, ShippingWebhookReceipt::count());
    }

    public function test_a_signature_revoked_while_waiting_for_the_store_lock_is_rejected(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $driver = \Mockery::mock(CarrierInterface::class);
        $driver->shouldReceive('verifyWebhookSignature')->twice()->andReturn(true, false);
        $driver->shouldReceive('normalizeTrackingEvent')->once()->andReturn([
            'status' => 6, 'occurred_at' => now()->subMinute()->toDateTimeString(), 'description' => 'Trusted normalized observation.',
        ]);
        $this->app->instance('carrier.test', $driver);
        $this->send($this->event($tenant, $shipment))->assertUnauthorized();
        self::assertSame(0, ShippingWebhookReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertSame(1, $shipment->fresh()->status->value);
    }

    public function test_adapter_output_cannot_replace_signed_tenant_parcel_or_test_provenance(): void
    {
        [$tenant, $shipment] = $this->fixture();
        [$other, $foreign] = $this->fixture();
        $driver = \Mockery::mock(CarrierInterface::class);
        $driver->shouldReceive('verifyWebhookSignature')->twice()->andReturnTrue();
        $driver->shouldReceive('normalizeTrackingEvent')->once()->andReturn([
            'status' => 6, 'occurred_at' => now()->subMinute()->toDateTimeString(), 'description' => 'Normalized event.',
            'tenant_id' => $other->id, 'shipment_id' => $foreign->id, 'is_test' => false, 'actor_id' => 999,
        ]);
        $this->app->instance('carrier.test', $driver);
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $this->assertDatabaseHas('shipment_events', ['tenant_id' => $tenant->id, 'shipment_id' => $shipment->id]);
        $this->assertDatabaseMissing('shipment_events', ['tenant_id' => $other->id]);
        self::assertTrue(ShipmentFulfillmentEvidence::firstOrFail()->is_test);
        self::assertSame(1, $foreign->fresh()->status->value);
    }

    public function test_same_provider_event_reference_is_independent_between_tenants(): void
    {
        [$first,$one] = $this->fixture();
        [$other,$two] = $this->fixture('other-tenant-test-secret-at-least32');
        $this->send($this->event($first, $one), 'shared-event')->assertStatus(202);
        $this->send($this->event($other, $two), 'shared-event', 'other-tenant-test-secret-at-least32')->assertStatus(202);
        self::assertSame(2, ShippingWebhookReceipt::count());
    }

    public function test_signed_wrong_tenant_shipment_and_wrong_provider_label_are_404(): void
    {
        [$first,$one] = $this->fixture();
        [$other,$two] = $this->fixture();
        $this->send($this->event($first, $two))->assertNotFound();
        ShipmentLabel::where('shipment_id', $one->id)->delete();
        $this->send($this->event($first, $one))->assertNotFound();
        self::assertSame(0, ShipmentEvent::count());
    }

    public function test_reusing_a_signed_event_key_for_changed_content_is_a_conflict(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $this->send($this->event($tenant, $shipment, 7))->assertStatus(409);
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertSame(1, ShipmentEvent::count());
    }

    public function test_late_progress_is_recorded_without_regressing_the_parent_shipment(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $earlier = [...$this->event($tenant, $shipment, 2), 'occurred_at' => now()->subMinute()->toDateTimeString()];
        $this->send($earlier, 'older-event')->assertStatus(202);
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->delivered_at);
        self::assertSame(2, ShipmentEvent::count());
    }

    public function test_invalid_status_and_future_timestamp_do_not_create_evidence(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $payload = $this->event($tenant, $shipment);
        $payload['status'] = 'nonsense';
        $this->send($payload)->assertStatus(422);
        $payload = $this->event($tenant, $shipment);
        $payload['occurred_at'] = now()->addDay()->toDateTimeString();
        $this->send($payload)->assertStatus(422);
        self::assertSame(0, ShippingWebhookReceipt::count());
    }

    public function test_test_carrier_is_inert_in_production_even_with_the_flag_enabled(): void
    {
        [$tenant,$shipment] = $this->fixture();
        $this->app->instance('env', 'production');
        $this->send($this->event($tenant, $shipment))->assertUnauthorized();
        self::assertSame(0, ShipmentEvent::count());
        $this->expectException(ValidationException::class);
        app(TestCarrier::class)->purchaseLabel((int) $tenant->id, (int) $shipment->id, (int) $this->provider->id, []);
    }

    public function test_tenant_label_simulation_is_replay_safe_private_and_not_a_live_booking(): void
    {
        Storage::fake('local');
        [$tenant,$shipment] = $this->fixture();
        ShipmentLabel::where('shipment_id', $shipment->id)->delete();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api');
        $first = $this->postJson('/api/tenant/v1/shipments/'.$shipment->id.'/labels', ['provider_id' => $this->provider->id])->assertCreated();
        $second = $this->postJson('/api/tenant/v1/shipments/'.$shipment->id.'/labels', ['provider_id' => $this->provider->id])->assertCreated();
        $this->getJson('/api/tenant/v1/shipments/'.$shipment->id.'/labels')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_test', true)->assertJsonPath('data.0.id', $first->json('data.id'));
        self::assertSame($first->json('data.id'), $second->json('data.id'));
        self::assertStringStartsWith('CJ-TEST-', $first->json('data.tracking_number'));
        self::assertSame($first->json('data.tracking_number'), $shipment->fresh()->tracking_number);
        self::assertSame(1, $shipment->fresh()->status->value);
        self::assertNull($shipment->fresh()->shipped_at);
        $label = ShipmentLabel::firstOrFail();
        Storage::disk('local')->assertExists($label->label_path);
        self::assertStringStartsWith('%PDF', Storage::disk('local')->get($label->label_path));
        self::assertStringContainsString('expiration=', $first->json('data.label_url')); // Storage::fake provides a synthetic temporary URL.
    }

    public function test_existing_adapter_label_is_reused_without_another_booking_even_after_dispatch(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $shipment->update(['status' => 4]);
        $existing = ShipmentLabel::where('shipment_id', $shipment->id)->firstOrFail();
        $driver = \Mockery::mock(CarrierInterface::class);
        $driver->shouldNotReceive('purchaseLabel');
        $this->app->instance('carrier.test', $driver);
        $label = app(ShipmentLabelServiceInterface::class)->createForShipment($tenant->id, $shipment->id, ['provider_id' => $this->provider->id]);
        self::assertSame($existing->id, $label->id);
        self::assertSame(1, ShipmentLabel::count());
    }

    public function test_new_adapter_booking_after_dispatch_is_rejected(): void
    {
        [$tenant, $shipment] = $this->fixture();
        ShipmentLabel::where('shipment_id', $shipment->id)->delete();
        $shipment->update(['status' => 4]);
        $this->expectException(ValidationException::class);
        app(ShipmentLabelServiceInterface::class)->createForShipment($tenant->id, $shipment->id, ['provider_id' => $this->provider->id]);
    }

    public function test_label_provider_choices_are_safe_active_store_specific_and_test_guarded(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api');
        $url = '/api/tenant/v1/shipments/'.$shipment->id.'/labels/providers';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.label_mode', 'test')->assertJsonPath('data.0.is_test', true)->assertJsonMissingPath('data.0.credentials');
        config(['shippingprovider.test_adapter_enabled' => false]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        [, $foreign] = $this->fixture();
        $this->getJson('/api/tenant/v1/shipments/'.$foreign->id.'/labels/providers')->assertNotFound();
    }

    public function test_label_deletion_checks_nested_shipment_and_retains_signed_tracking_evidence(): void
    {
        [$tenant, $shipment] = $this->fixture();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $label = ShipmentLabel::where('shipment_id', $shipment->id)->firstOrFail();
        $this->send($this->event($tenant, $shipment))->assertStatus(202);
        $this->actingAs($staff, 'tenant-api');
        $this->deleteJson('/api/tenant/v1/shipments/999999/labels/'.$label->id)->assertNotFound();
        $this->deleteJson('/api/tenant/v1/shipments/'.$shipment->id.'/labels/'.$label->id)->assertUnprocessable();
        self::assertNotNull($label->fresh());
        self::assertSame(1, ShippingWebhookReceipt::count());
    }

    public function test_tenant_label_endpoint_cannot_attach_to_a_foreign_shipment(): void
    {
        [$tenant,$own] = $this->fixture();
        [$other,$foreign] = $this->fixture();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/shipments/'.$foreign->id.'/labels', ['provider_id' => $this->provider->id])->assertNotFound();
        self::assertSame(2, DB::table('shipment_labels')->count());
    }
}
