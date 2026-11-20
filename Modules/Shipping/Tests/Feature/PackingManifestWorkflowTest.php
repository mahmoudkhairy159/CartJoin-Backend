<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Order\App\Models\OrderItem;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionRepositoryInterface;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\FulfillmentProjectionState;
use Modules\Shipping\App\Enums\PackingManifestAction;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Exceptions\PackingManifestConflict;
use Modules\Shipping\App\Jobs\ProjectWholeOrderFulfillment;
use Modules\Shipping\App\Jobs\ReconcileWholeOrderFulfillment;
use Modules\Shipping\App\Models\FulfillmentProjectionRequest;
use Modules\Shipping\App\Models\FulfillmentProjectionRetry;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\Shipping\App\Models\ShipmentItemAllocation;
use Modules\Shipping\App\Repositories\FulfillmentProjectionRepository;
use Modules\Shipping\App\resources\User\Shipment\ShipmentResource;
use Modules\Shipping\App\Services\FulfillmentProjectionService;
use Modules\Shipping\App\Services\PackingManifestService;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Repositories\ShipmentLabelRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class PackingManifestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $operator;

    private VendorAdmin $seller;

    private Order $order;

    private OrderItem $item;

    private Shipment $first;

    private Shipment $second;

    private PackingManifestServiceInterface $packing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        $vendorRole = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => 1]);
        $this->seller = VendorAdmin::factory()->create(['vendor_id' => $vendor->id, 'role_id' => $vendorRole->id]);
        TenantVendor::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED]);
        $currency = Currency::factory()->create();
        $this->asTenant();
        $this->order = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id,
            'user_id' => null, 'vendor_id' => $vendor->id, 'currency_id' => $currency->id,
            'notes' => 'PRIVATE BUYER NOTE NEVER IN PACKING', 'payment_status' => PaymentStatus::PENDING,
            'placed_at' => now()->subHour()]);
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'vendor_id' => $vendor->id, 'product_id' => null, 'variant_id' => null, 'quantity' => 3]);
        $this->first = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id, 'vendor_id' => $vendor->id, 'status' => 1]);
        $this->second = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id, 'vendor_id' => $vendor->id, 'status' => 1]);
        $this->packing = app(PackingManifestServiceInterface::class);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function asTenant(?TenantAdmin $actor = null): void
    {
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($actor ?? $this->operator, 'tenant-api');
    }

    private function asVendor(): void
    {
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::VENDOR_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($this->seller, 'vendor-api');
    }

    private function command(array $extra = []): array
    {
        $state = $this->packing->state($this->order->id);

        return ['idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'],
            'content_fingerprint' => $state['content_fingerprint'], 'message' => 'Inspected these synthetic purchased quantities and parcels.', ...$extra];
    }

    private function rows(int $first = 1, int $second = 2): array
    {
        return [['shipment_id' => $this->first->id, 'order_item_id' => $this->item->id, 'quantity' => $first],
            ['shipment_id' => $this->second->id, 'order_item_id' => $this->item->id, 'quantity' => $second]];
    }

    private function saved(): array
    {
        return $this->packing->save($this->order->id, $this->command(['allocations' => $this->rows()]));
    }

    public function test_shipment_creation_replays_after_sealing_without_creating_an_extra_parcel(): void
    {
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $payload = ['order_id' => $this->order->id, 'carrier' => 'Fixture carrier'];
        $created = $this->postJson('/api/tenant/v1/shipments', $payload, $headers)->assertCreated();
        $parcelId = (int) $created->json('data.id');

        $this->asTenant();
        $this->packing->save($this->order->id, $this->command(['allocations' => [
            ...$this->rows(second: 1),
            ['shipment_id' => $parcelId, 'order_item_id' => $this->item->id, 'quantity' => 1],
        ]]));
        $this->packing->seal($this->order->id, $this->command());

        $this->postJson('/api/tenant/v1/shipments', $payload, $headers)
            ->assertCreated()->assertJsonPath('data.id', $parcelId);
        $this->postJson('/api/tenant/v1/shipments', [...$payload, 'carrier' => 'Changed carrier'], $headers)
            ->assertConflict();
        $this->postJson('/api/tenant/v1/shipments', $payload, ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable();
        self::assertSame(3, Shipment::query()->where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->count());
    }

    public function test_confirmation_http_contract_and_reasoned_retry_preserve_source_and_generation(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $base = '/api/tenant/v1/shipping/orders/'.$this->order->id.'/packing';
        $command = $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => true]);
        $this->postJson($base.'/confirm-physical', [...$command, 'tenant_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->postJson($base.'/confirm-physical', $command)->assertOk()->assertJsonPath('data.physical_progress.delivered_quantity', 1);
        $this->postJson($base.'/confirm-physical', $command)->assertOk()->assertJsonPath('data.replayed', true);
        $this->asTenant();
        $retry = $this->command();
        FulfillmentProjectionRequest::firstOrFail()->update(['state' => FulfillmentProjectionState::ATTENTION, 'attempts' => 5]);
        $before = FulfillmentProjectionRequest::firstOrFail()->requested_generation;
        $this->postJson($base.'/retry-fulfillment', $retry)->assertOk()->assertJsonPath('data.replayed', false);
        $this->postJson($base.'/retry-fulfillment', $retry)->assertOk()->assertJsonPath('data.replayed', true);
        self::assertSame($before + 1, FulfillmentProjectionRequest::firstOrFail()->requested_generation);
        $retryReceipt = FulfillmentProjectionRetry::firstOrFail();
        self::assertSame(5, $retryReceipt->previous_projection['attempts']);
        self::assertSame(FulfillmentProjectionState::ATTENTION->value, $retryReceipt->previous_projection['state']);
        self::assertSame(0, FulfillmentProjectionRequest::firstOrFail()->attempts);
        self::assertSame(1, ShipmentFulfillmentEvidence::count());
    }

    public function test_buyer_progress_shows_partial_units_without_internal_reasons_evidence_or_other_buyers(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => true]));
        $buyer = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $this->order->update(['user_id' => $buyer->id]);
        $this->actingAs($buyer, 'user-api');
        $url = '/api/user/v1/shipments/orders/'.$this->order->id.'/progress';
        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->getJson($url)->assertOk()
            ->assertJsonPath('data.delivered_quantity', 0)->assertJsonPath('data.all_delivered', false)
            ->assertJsonPath('data.dispatched_at', null)->assertJsonPath('data.is_test', true);
        self::assertStringNotContainsString('evidence_ids', $response->getContent());
        self::assertStringNotContainsString('Inspected these', $response->getContent());
        $this->order->update(['user_id' => null]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_generic_order_status_cannot_bypass_the_physical_receipt_boundary(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING]);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::SHIPPED, $this->operator, 'Claim without parcel evidence.');
    }

    public function test_test_booking_cannot_be_laundered_into_live_store_delivery(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $provider = ShippingProvider::create(['name' => 'Synthetic test label provenance', 'code' => 'synthetic-test-provenance']);
        ShipmentLabel::create(['tenant_id' => $this->tenant->id, 'shipment_id' => $this->first->id,
            'provider_id' => $provider->id, 'label_path' => 'shipping-test-labels/preview-only.pdf']);
        $this->expectException(ValidationException::class);
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->first->id,
            'physical_status' => 6, 'occurred_at' => now()->toIso8601String(), 'is_test' => false]));
    }

    public function test_buyer_invoice_allows_pre_handoff_cancel_and_hides_it_after_partial_evidence(): void
    {
        $buyer = User::factory()->create();
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id, 'user_id' => $buyer->id,
            'currency_id' => $this->order->currency_id, 'invoice_number' => 'SYNTHETIC-PARTIAL-CANCEL', 'series' => 'preview',
            'idempotency_key' => (string) Str::uuid(), 'subtotal' => '30.00', 'discount_total' => '0.00', 'tax_total' => '0.00',
            'shipping_total' => '0.00', 'grand_total' => '30.00', 'tax_rate' => '0.00',
            'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $this->order->update(['user_id' => $buyer->id, 'invoice_id' => $invoice->id]);
        $this->actingAs($buyer, 'user-api');
        $url = '/api/user/v1/invoices/'.$invoice->id;
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->getJson($url)->assertOk()->assertJsonPath('data.orders.0.can_cancel', true);
        $this->asTenant();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => false]));
        $this->actingAs($buyer, 'user-api');
        $this->getJson($url)->assertOk()->assertJsonPath('data.orders.0.can_cancel', false);
        $this->postJson($url.'/orders/'.$this->order->id.'/cancel')->assertUnprocessable();
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
    }

    public function test_partial_retained_handoff_prevents_cancellation_payment_replacement_and_failure_release(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => false]));
        $orders = app(OrderServiceInterface::class);
        self::assertFalse($orders->mayCancel($this->order, $this->operator));
        $port = app(PhysicalHandoffReadInterface::class);
        self::assertTrue($port->hasForOrder($this->tenant->id, $this->order->id));
        try {
            $orders->updateStatus($this->order, OrderStatus::CANCELLED, $this->operator);
            self::fail('Partial delivered units cannot be cancelled and released.');
        } catch (InvalidOrderStatusTransitionException) {
            self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        }
        $orders->failOrder($this->order, 'Synthetic failed attempt after partial handoff.');
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::FAILED, $this->order->fresh()->payment_status);
    }

    public function test_store_confirmation_is_reasoned_idempotent_and_cannot_be_replayed_with_changed_content(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $command = $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => true]);
        $first = $this->packing->confirmPhysical($this->order->id, $command);
        self::assertFalse($first['replayed']);
        self::assertTrue($this->packing->confirmPhysical($this->order->id, $command)['replayed']);
        self::assertSame(1, ShipmentFulfillmentEvidence::count());
        $assessment = app(FulfillmentAssessmentServiceInterface::class)->forOrder($this->tenant->id, $this->order->id);
        self::assertFalse($assessment->allDelivered);
        self::assertTrue($assessment->isTest);
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::PENDING, $this->order->fresh()->payment_status);
        $this->expectException(PackingManifestConflict::class);
        $this->packing->confirmPhysical($this->order->id, [...$command, 'message' => 'Changed the claim after its first recorded acceptance.']);
    }

    public function test_vendor_cannot_supply_independent_store_confirmation(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $command = $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->toIso8601String(), 'is_test' => true]);
        $this->asVendor();
        $this->expectException(AuthorizationException::class);
        $this->packing->confirmPhysical($this->order->id, $command);
    }

    public function test_store_confirmation_requires_current_seal_and_actual_time(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $command = $this->command(['shipment_id' => $this->first->id, 'physical_status' => 6,
            'occurred_at' => now()->addDay()->toIso8601String(), 'is_test' => true]);
        try {
            $this->packing->confirmPhysical($this->order->id, $command);
            self::fail('Future physical confirmation must be rejected.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('occurred_at', $error->errors());
        }
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        $this->expectException(PackingManifestConflict::class);
        $this->packing->confirmPhysical($this->order->id, [...$command, 'expected_revision' => 900]);
    }

    public function test_reading_a_legacy_order_does_not_invent_a_manifest_or_packing_receipt(): void
    {
        $state = $this->packing->state($this->order->id);
        self::assertSame(1, $state['revision']);
        self::assertFalse($state['complete']);
        self::assertNull($state['sealed_at']);
        self::assertSame(0, ShipmentFulfillmentManifest::count());
        self::assertSame(0, ShipmentFulfillmentEvent::count());
        self::assertStringNotContainsString('PRIVATE BUYER NOTE', json_encode($state, JSON_THROW_ON_ERROR));
    }

    public function test_partial_packing_cannot_be_confirmed_as_complete(): void
    {
        $state = $this->packing->save($this->order->id, $this->command(['allocations' => [$this->rows()[0]]]));
        self::assertFalse($state['complete']);
        self::assertFalse($state['can_seal']);
        $this->expectException(ValidationException::class);
        $this->packing->seal($this->order->id, $this->command());
    }

    public function test_explanation_codes_are_stable_across_languages_without_changing_packing(): void
    {
        app()->setLocale('ar');
        $arabic = $this->packing->state($this->order->id);
        app()->setLocale('en');
        $english = $this->packing->state($this->order->id);
        self::assertSame(['incomplete'], $arabic['readiness_error_codes']);
        self::assertSame($arabic['readiness_error_codes'], $english['readiness_error_codes']);
        self::assertNotSame($arabic['readiness_errors'], $english['readiness_errors']);
        self::assertSame($arabic['content_fingerprint'], $english['content_fingerprint']);
        self::assertNull($english['order_blocked_code']);
        $this->order->update(['status' => OrderStatus::CANCELLED]);
        self::assertSame('order_state', $this->packing->state($this->order->id)['order_blocked_code']);
        self::assertSame(0, ShipmentFulfillmentManifest::count());
    }

    public function test_split_purchased_quantities_can_be_confirmed_without_claiming_dispatch_delivery_or_payment(): void
    {
        $saved = $this->saved();
        self::assertTrue($saved['complete']);
        self::assertTrue($saved['can_seal']);
        $sealed = $this->packing->seal($this->order->id, $this->command());
        self::assertSame(PackingManifestState::SEALED->value, $sealed['status']);
        self::assertSame(3, $sealed['sealed_revision']);
        self::assertCount(2, ShipmentFulfillmentManifest::firstOrFail()->sealed_snapshot['allocations']);
        self::assertSame(PaymentStatus::PENDING, $this->order->fresh()->payment_status);
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertNull($this->first->fresh()->shipped_at);
        self::assertNull($this->second->fresh()->delivered_at);
        self::assertSame(2, ShipmentFulfillmentEvent::count());
    }

    public function test_an_unused_active_parcel_must_be_resolved_before_complete_packing(): void
    {
        $this->packing->save($this->order->id, $this->command(['allocations' => [$this->rows(3)[0]]]));
        self::assertFalse($this->packing->state($this->order->id)['complete']);
        $this->expectException(ValidationException::class);
        $this->packing->seal($this->order->id, $this->command());
    }

    public function test_a_draft_can_be_cleared_deliberately_without_deleting_its_previous_receipt(): void
    {
        $this->saved();
        $state = $this->packing->save($this->order->id, $this->command(['allocations' => []]));
        self::assertSame([], $state['allocations']);
        self::assertSame(0, ShipmentItemAllocation::count());
        self::assertSame(2, ShipmentFulfillmentEvent::count());
        self::assertCount(2, ShipmentFulfillmentEvent::oldest('id')->firstOrFail()->snapshot['allocations']);
    }

    public function test_overallocation_duplicate_and_nonpositive_quantities_never_replace_a_valid_draft(): void
    {
        $this->saved();
        foreach ([$this->rows(2, 2), [$this->rows()[0], $this->rows()[0]], $this->rows(0, 3), $this->rows(-1, 4)] as $rows) {
            try {
                $this->packing->save($this->order->id, $this->command(['allocations' => $rows]));
                self::fail('Invalid quantities must be rejected.');
            } catch (ValidationException) {
                self::assertSame(2, ShipmentItemAllocation::count());
                self::assertSame(1, ShipmentFulfillmentEvent::count());
            }
        }
    }

    public function test_item_ids_from_another_order_are_not_found(): void
    {
        $other = Order::factory()->create(['tenant_id' => $this->tenant->id, 'currency_id' => $this->order->currency_id, 'user_id' => null]);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $other->id]);
        $this->expectException(ModelNotFoundException::class);
        $this->packing->save($this->order->id, $this->command(['allocations' => [
            ['shipment_id' => $this->first->id, 'order_item_id' => $item->id, 'quantity' => 1],
        ]]));
    }

    public function test_identical_retry_returns_the_original_receipt_and_changed_retry_conflicts(): void
    {
        $command = $this->command(['allocations' => $this->rows()]);
        $first = $this->packing->save($this->order->id, $command);
        $replay = $this->packing->save($this->order->id, $command);
        self::assertTrue($replay['replayed']);
        self::assertSame($first['receipt']['id'], $replay['receipt']['id']);
        self::assertSame(1, ShipmentFulfillmentEvent::count());
        $this->expectException(PackingManifestConflict::class);
        $this->packing->save($this->order->id, [...$command, 'message' => 'Different instructions must not reuse the earlier request key.']);
    }

    public function test_a_parcel_change_invalidates_a_previously_inspected_fingerprint(): void
    {
        $command = $this->command(['allocations' => $this->rows()]);
        $this->first->update(['tracking_number' => 'SYNTHETIC-NEW-TRACKING']);
        $this->expectException(PackingManifestConflict::class);
        $this->packing->save($this->order->id, $command);
    }

    public function test_reopening_before_handoff_retains_the_earlier_complete_snapshot(): void
    {
        $this->saved();
        $sealed = $this->packing->seal($this->order->id, $this->command());
        $state = $this->packing->reopen($this->order->id, $this->command());
        self::assertSame(PackingManifestState::DRAFT->value, $state['status']);
        self::assertNull($state['sealed_at']);
        $receipt = ShipmentFulfillmentEvent::findOrFail($sealed['receipt']['id']);
        self::assertSame(PackingManifestAction::SEALED, $receipt->action);
        self::assertCount(2, $receipt->snapshot['allocations']);
    }

    public function test_handoff_prevents_reopening_a_confirmed_plan(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->first->update(['status' => ShipmentStatus::DISPATCHED, 'shipped_at' => now()]);
        self::assertFalse($this->packing->state($this->order->id)['can_reopen']);
        $this->expectException(ValidationException::class);
        $this->packing->reopen($this->order->id, $this->command());
    }

    private function carrierObservation(ShipmentStatus $status): void
    {
        app(CarrierObservationInterface::class)->recordCarrier(new VerifiedCarrierObservation(
            tenantId: (int) $this->tenant->id, shipmentId: (int) $this->first->id,
            providerId: 10, receiptId: 20, eventKey: hash('sha256', 'packing-carrier-event'),
            payloadHash: hash('sha256', 'verified-packing-payload'), status: $status,
            occurredAt: CarbonImmutable::now()->subMinute(), isTest: true,
        ));
    }

    public function test_physical_assessment_uses_retained_evidence_for_every_sealed_quantity_without_mutating_order(): void
    {
        $this->order->forceFill(['placed_at' => now()->subHour()])->save();
        $assessment = app(FulfillmentAssessmentServiceInterface::class);
        self::assertSame(['packing_not_sealed'], $assessment->forOrder($this->tenant->id, $this->order->id)->blockers);
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $packingReceipts = ShipmentFulfillmentEvent::count();
        // Generic editable statuses are intentionally not evidence.
        $this->first->update(['status' => ShipmentStatus::DELIVERED]);
        $this->second->update(['status' => ShipmentStatus::DELIVERED]);
        self::assertFalse($assessment->forOrder($this->tenant->id, $this->order->id)->allDelivered);
        foreach ([$this->first, $this->second] as $parcel) {
            app(CarrierObservationInterface::class)->recordCarrier(new VerifiedCarrierObservation(
                tenantId: (int) $this->tenant->id, shipmentId: (int) $parcel->id,
                providerId: 10, receiptId: (int) $parcel->id, eventKey: hash('sha256', 'assessment:'.$parcel->id),
                payloadHash: hash('sha256', 'assessment-payload:'.$parcel->id), status: ShipmentStatus::DELIVERED,
                occurredAt: CarbonImmutable::now()->subMinute(), isTest: true,
            ));
            $result = $assessment->forOrder($this->tenant->id, $this->order->id);
            self::assertSame($parcel->id === $this->second->id, $result->allDelivered);
        }
        self::assertTrue($result->allDispatched);
        self::assertTrue($result->isTest);
        self::assertNull($result->dispatchedAt);
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::PENDING, $this->order->fresh()->payment_status);
        self::assertSame(0, $this->order->statusHistory()->count());
        self::assertSame($packingReceipts, ShipmentFulfillmentEvent::count());
    }

    public function test_physical_assessment_rechecks_changed_refunded_quantities_against_the_seal(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->item->forceFill(['refunded_qty' => 1])->save();
        $result = app(FulfillmentAssessmentServiceInterface::class)
            ->forOrder($this->tenant->id, $this->order->id);
        self::assertFalse($result->packingComplete);
        self::assertFalse($result->allDelivered);
        self::assertSame(['allocation_incomplete'], $result->blockers);
    }

    public function test_internal_physical_assessment_cannot_select_another_tenant_context(): void
    {
        $other = Tenant::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        app(FulfillmentAssessmentServiceInterface::class)
            ->forOrder($other->id, $this->order->id);
    }

    public function test_internal_physical_assessment_cannot_read_an_order_from_another_tenant(): void
    {
        $other = Tenant::factory()->create();
        $foreign = Order::factory()->confirmed()->create(['tenant_id' => $other->id, 'currency_id' => $this->order->currency_id,
            'vendor_id' => null, 'user_id' => null]);
        $this->expectException(ModelNotFoundException::class);
        app(FulfillmentAssessmentServiceInterface::class)
            ->forOrder($this->tenant->id, $foreign->id);
    }

    private function projection(): FulfillmentProjectionInterface
    {
        config(['shipping.auto_fulfillment_enabled' => true, 'shipping.auto_fulfillment_tenant_ids' => [(int) $this->tenant->id]]);
        $this->app->bind(FulfillmentProjectionRepositoryInterface::class,
            FulfillmentProjectionRepository::class);
        $this->app->bind(FulfillmentProjectionInterface::class,
            FulfillmentProjectionService::class);
        Bus::fake([ProjectWholeOrderFulfillment::class]);
        Event::fake([OrderStatusChanged::class,
            OrderDelivered::class]);

        return app(FulfillmentProjectionInterface::class);
    }

    private function deliveredEvidenceForProjection(): void
    {
        foreach ([$this->first, $this->second] as $parcel) {
            app(CarrierObservationInterface::class)->recordCarrier(new VerifiedCarrierObservation(
                tenantId: (int) $this->tenant->id, shipmentId: (int) $parcel->id,
                providerId: 10, receiptId: (int) $parcel->id, eventKey: hash('sha256', 'projection:'.$parcel->id),
                payloadHash: hash('sha256', 'projection-payload:'.$parcel->id), status: ShipmentStatus::DELIVERED,
                occurredAt: CarbonImmutable::now()->subMinute(), isTest: false,
            ));
        }
    }

    public function test_projection_applies_every_qualified_stage_once_with_durable_progress(): void
    {
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'settlement_completed_at' => now()->subMinutes(30),
            'placed_at' => now()->subHour()])->save();
        $stock = \Mockery::mock(OrderServiceInterface::class);
        $stock->shouldReceive('prepareForDispatch')->twice()->with($this->tenant->id, $this->order->id)->andReturnNull();
        $this->app->instance(OrderServiceInterface::class, $stock);
        $projector = $this->projection();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $projector->request($this->tenant->id, $this->order->id);
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        $request = FulfillmentProjectionRequest::query()->firstOrFail();
        self::assertSame(FulfillmentProjectionState::BLOCKED, $request->state);
        self::assertContains('awaiting_physical_evidence', $request->blockers);
        $this->deliveredEvidenceForProjection();
        $projector->request($this->tenant->id, $this->order->id);
        $projector->project($this->tenant->id, $this->order->id);
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
        self::assertSame(PaymentStatus::PAID, $this->order->fresh()->payment_status);
        self::assertSame(3, OrderFulfillmentReceipt::count());
        self::assertSame(3, $this->order->statusHistory()->count());
        self::assertSame(FulfillmentProjectionState::COMPLETE, $request->fresh()->state);
        self::assertSame($request->fresh()->requested_generation, $request->fresh()->processed_generation);
        Event::assertDispatchedTimes(OrderDelivered::class, 1);
    }

    public function test_reasoned_store_delivery_advances_only_after_every_parcel_and_financial_release(): void
    {
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'settlement_completed_at' => now(), 'placed_at' => now()->subHour()])->save();
        $stock = \Mockery::mock(OrderServiceInterface::class);
        $stock->shouldReceive('prepareForDispatch')->times(3)->andReturnUsing(fn () => $this->order->fresh());
        $this->app->instance(OrderServiceInterface::class, $stock);
        $projector = $this->projection();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->first->id,
            'physical_status' => 6, 'occurred_at' => now()->subMinute()->toIso8601String(), 'is_test' => false]));
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        $this->packing->confirmPhysical($this->order->id, $this->command(['shipment_id' => $this->second->id,
            'physical_status' => 6, 'occurred_at' => now()->toIso8601String(), 'is_test' => false]));
        $projector->project($this->tenant->id, $this->order->id);
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(OrderStatus::DELIVERED, $this->order->fresh()->status);
        self::assertSame(3, OrderFulfillmentReceipt::count());
        self::assertNull(OrderFulfillmentReceipt::where('target_status', 4)->firstOrFail()->occurred_at);
        self::assertFalse(OrderFulfillmentReceipt::where('target_status', 5)->firstOrFail()->is_test);
        Event::assertDispatchedTimes(OrderDelivered::class, 1);
    }

    public function test_projection_recovers_a_payment_hold_without_needing_another_carrier_callback(): void
    {
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'settlement_completed_at' => null,
            'placed_at' => now()->subHour()])->save();
        $projector = $this->projection();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $projector->request($this->tenant->id, $this->order->id);
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
        $this->order->forceFill(['settlement_completed_at' => now()])->save();
        $this->travel(6)->minutes();
        try {
            $repository = app(FulfillmentProjectionRepositoryInterface::class);
            self::assertCount(1, $repository->due($this->tenant->id, 0));
            $projector->project($this->tenant->id, $this->order->id);
            self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        } finally {
            $this->travelBack();
        }
    }

    public function test_projection_stock_failure_retains_retry_state_and_stops_after_five_attempts(): void
    {
        $this->order->forceFill(['payment_status' => PaymentStatus::PAID, 'settlement_completed_at' => now(),
            'placed_at' => now()->subHour()])->save();
        $stock = \Mockery::mock(OrderServiceInterface::class);
        $stock->shouldReceive('prepareForDispatch')->times(5)->andThrow(new \DomainException('Synthetic stock failure.'));
        $this->app->instance(OrderServiceInterface::class, $stock);
        $projector = $this->projection();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->deliveredEvidenceForProjection();
        $projector->request($this->tenant->id, $this->order->id);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $projector->project($this->tenant->id, $this->order->id);
            $request = FulfillmentProjectionRequest::query()->firstOrFail();
            self::assertSame($attempt, $request->attempts);
            self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
            self::assertSame(0, OrderFulfillmentReceipt::count());
            DB::table('shipment_fulfillment_projection_requests')->where('id', $request->id)->update(['available_at' => now()->subMinute()]);
        }
        $projector->project($this->tenant->id, $this->order->id);
        self::assertSame(FulfillmentProjectionState::ATTENTION, $request->fresh()->state);
        self::assertCount(0, app(FulfillmentProjectionRepositoryInterface::class)->due($this->tenant->id, 0));
    }

    public function test_projection_reconciliation_repairs_missing_work_for_a_real_seal_without_inventing_evidence(): void
    {
        $projector = $this->projection();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        DB::table('shipment_fulfillment_projection_requests')->where('tenant_id', $this->tenant->id)->where('order_id', $this->order->id)->delete();
        Bus::fake([ProjectWholeOrderFulfillment::class]);
        $repository = app(FulfillmentProjectionRepositoryInterface::class);
        self::assertCount(1, $repository->unrequestedSeals($this->tenant->id, 0));
        (new ReconcileWholeOrderFulfillment($this->tenant->id))->handle($repository, $projector);
        self::assertSame(1, FulfillmentProjectionRequest::count());
        self::assertCount(0, $repository->unrequestedSeals($this->tenant->id, 0));
        Bus::assertDispatchedTimes(ProjectWholeOrderFulfillment::class, 1);
        self::assertSame(0, OrderFulfillmentReceipt::count());
        self::assertSame(0, ShipmentFulfillmentEvidence::count());
        self::assertSame(OrderStatus::CONFIRMED, $this->order->fresh()->status);
    }

    public function test_immutable_handoff_prevents_reopen_even_when_operational_status_is_pending(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $this->carrierObservation(ShipmentStatus::DISPATCHED);
        self::assertSame(ShipmentStatus::PENDING, $this->first->fresh()->status);
        $state = $this->packing->state($this->order->id);
        self::assertFalse($state['can_reopen']);
        self::assertTrue($state['parcels'][0]['has_handoff_evidence']);
        self::assertTrue($state['parcels'][0]['has_test_evidence']);
        $this->expectException(ValidationException::class);
        $this->packing->reopen($this->order->id, $this->command());
    }

    public function test_new_carrier_evidence_invalidates_a_previous_packing_fingerprint(): void
    {
        $command = $this->command(['allocations' => $this->rows()]);
        $before = $command['content_fingerprint'];
        $this->carrierObservation(ShipmentStatus::PICKED);
        self::assertNotSame($before, $this->packing->state($this->order->id)['content_fingerprint']);
        $this->expectException(PackingManifestConflict::class);
        $this->packing->save($this->order->id, $command);
    }

    public function test_immutable_handoff_blocks_voiding_when_manual_status_alone_would_allow_it(): void
    {
        $this->carrierObservation(ShipmentStatus::DISPATCHED);
        $this->expectException(ValidationException::class);
        $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->first->id]));
    }

    public function test_void_capability_is_absent_when_no_eligible_parcel_remains(): void
    {
        $this->carrierObservation(ShipmentStatus::DISPATCHED);
        self::assertTrue($this->packing->state($this->order->id)['can_void']);
        $this->second->forceFill(['voided_at' => now(), 'voided_reason' => 'Unused synthetic parcel.'])->save();
        self::assertFalse($this->packing->state($this->order->id)['can_void']);
    }

    public function test_voiding_an_unused_parcel_retains_it_and_allows_the_remaining_quantities_to_be_packed(): void
    {
        $voided = $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id]));
        self::assertNotNull($this->second->fresh()->voided_at);
        self::assertSame(PackingManifestAction::PARCEL_VOIDED->value, $voided['receipt']['action']);
        self::assertSame(2, Shipment::count());
        $this->packing->save($this->order->id, $this->command(['allocations' => [$this->rows(3)[0]]]));
        self::assertTrue($this->packing->seal($this->order->id, $this->command())['complete']);
    }

    public function test_booking_evidence_blocks_void_and_an_unavailable_booking_registry_fails_closed(): void
    {
        app()->bind(CarrierBookingEvidenceInterface::class, fn () => new class implements CarrierBookingEvidenceInterface
        {
            public function hasBooking(int $tenantId, int $shipmentId): bool
            {
                return true;
            }
        });
        $container = new Container;
        $container->instance(OrderAmendmentGuardInterface::class, app(OrderAmendmentGuardInterface::class));
        $withoutBookingRegistry = new PackingManifestService(app(PackingManifestRepositoryInterface::class), $container);

        foreach ([$this->packing, $withoutBookingRegistry] as $service) {
            try {
                $service->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id]));
                self::fail('Carrier booking evidence must be checked before void.');
            } catch (ValidationException) {
                self::assertNull($this->second->fresh()->voided_at);
                self::assertSame(0, ShipmentFulfillmentEvent::count());
            }
        }
    }

    public function test_a_viewer_cannot_gain_packing_authority_from_a_request_body_or_a_stale_role(): void
    {
        $command = $this->command(['allocations' => $this->rows()]);
        $this->operator->role->update(['permission_type' => 2, 'permissions' => ['shipments.show']]);
        self::assertFalse($this->packing->state($this->order->id)['can_save']);
        $this->expectException(AuthorizationException::class);
        $this->packing->save($this->order->id, [...$command, 'actor_type' => 1]);
    }

    public function test_vendor_can_pack_its_snapshot_order_without_current_product_rows(): void
    {
        $this->asVendor();
        $saved = $this->saved();
        self::assertTrue($saved['complete']);
        self::assertTrue($this->packing->seal($this->order->id, $this->command())['replayed'] === false);
        self::assertArrayNotHasKey('actor_id', $saved['receipt']);
        self::assertArrayNotHasKey('idempotency_key', $saved['receipt']);
    }

    public function test_vendor_cannot_adopt_legacy_handoff_claims_into_a_new_plan(): void
    {
        $this->first->update(['status' => ShipmentStatus::IN_TRANSIT]);
        $this->asVendor();
        self::assertFalse($this->packing->state($this->order->id)['can_save']);
        $this->expectException(ValidationException::class);
        $this->saved();
    }

    public function test_parcel_creation_capability_uses_its_own_permission_and_current_order_state(): void
    {
        self::assertTrue($this->packing->state($this->order->id)['can_create_parcel']);
        $this->operator->role->update(['permission_type' => 2, 'permissions' => ['shipments.show', 'shipments.create']]);
        $state = $this->packing->state($this->order->id);
        self::assertTrue($state['can_create_parcel']);
        self::assertFalse($state['can_save']);
        $this->operator->role->update(['permissions' => ['shipments.show', 'shipments.fulfillment']]);
        self::assertFalse($this->packing->state($this->order->id)['can_create_parcel']);
        $this->operator->role->update(['permission_type' => 1]);
        $this->order->update(['status' => OrderStatus::SHIPPED]);
        self::assertFalse($this->packing->state($this->order->id)['can_create_parcel']);
    }

    public function test_sealed_manifest_and_platform_reader_cannot_offer_parcel_creation(): void
    {
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        self::assertFalse($this->packing->state($this->order->id)['can_create_parcel']);
        app(TenantContextInterface::class)->end();
        $this->actingAs(Admin::factory()->create(), 'admin-api');
        self::assertFalse($this->packing->state($this->order->id)['can_create_parcel']);
    }

    public function test_platform_packing_overview_is_read_only(): void
    {
        $admin = Admin::factory()->create();
        app(TenantContextInterface::class)->end();
        $this->actingAs($admin, 'admin-api');
        self::assertFalse($this->packing->state($this->order->id)['can_save']);
        $this->expectException(AuthorizationException::class);
        $this->saved();
    }

    public function test_http_unknown_identity_fields_and_missing_reasons_return_project_validation_envelope(): void
    {
        $url = '/api/tenant/v1/shipping/orders/'.$this->order->id.'/packing/save';
        $command = $this->command(['allocations' => $this->rows(), 'tenant_id' => $this->tenant->id]);
        $this->postJson($url, ['allocations' => []])->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->postJson($url, $command)
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    }

    public function test_http_tenant_can_save_and_a_different_store_gets_not_found(): void
    {
        $url = '/api/tenant/v1/shipping/orders/'.$this->order->id.'/packing';
        $this->postJson($url.'/save', $this->command(['allocations' => $this->rows()]))->assertOk()->assertJsonPath('data.revision', 2);
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        app(TenantContextInterface::class)->end();
        $this->actingAs($actor, 'tenant-api')->getJson($url)->assertNotFound();
    }

    public function test_settled_refunded_units_are_accounted_for_without_erasing_the_purchased_snapshot(): void
    {
        DB::table('order_items')->where('id', $this->item->id)->update(['refunded_qty' => 1]);
        $saved = $this->packing->save($this->order->id, $this->command(['allocations' => $this->rows(1, 1)]));
        self::assertSame(3, $saved['items'][0]['quantity']);
        self::assertSame(1, $saved['items'][0]['refunded_quantity']);
        self::assertSame(2, $saved['items'][0]['required_quantity']);
        self::assertTrue($saved['complete']);
        $this->packing->seal($this->order->id, $this->command());
        self::assertSame(3, $this->item->fresh()->quantity);
    }

    public function test_a_refunded_quantity_change_requires_fresh_inspection_before_sealing(): void
    {
        $this->saved();
        $command = $this->command();
        DB::table('order_items')->where('id', $this->item->id)->update(['refunded_qty' => 1]);
        $this->expectException(PackingManifestConflict::class);
        $this->packing->seal($this->order->id, $command);
    }

    public function test_pending_cancelled_and_completed_orders_are_not_advanced_by_packing(): void
    {
        foreach ([OrderStatus::PENDING, OrderStatus::CANCELLED, OrderStatus::DELIVERED, OrderStatus::REFUNDED] as $status) {
            $this->order->forceFill(['status' => $status])->save();
            self::assertFalse($this->packing->state($this->order->id)['can_save']);
            try {
                $this->saved();
                self::fail('This order status cannot be advanced by packing.');
            } catch (ValidationException) {
                self::assertSame(0, ShipmentFulfillmentEvent::count());
            }
        }
    }

    public function test_inventory_settlement_review_blocks_new_packing_without_changing_money(): void
    {
        $this->order->forceFill(['settlement_review_at' => now()])->save();
        self::assertFalse($this->packing->state($this->order->id)['can_save']);
        $this->expectException(ValidationException::class);
        $this->saved();
    }

    public function test_http_packing_requires_authentication_and_explicit_fulfillment_permission(): void
    {
        $url = '/api/tenant/v1/shipping/orders/'.$this->order->id.'/packing';
        $command = $this->command(['allocations' => $this->rows()]);
        Auth::forgetGuards();
        $this->getJson($url)->assertUnauthorized();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['shipments.show']]);
        $viewer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($viewer, 'tenant-api')->postJson($url.'/save', $command)->assertForbidden();
    }

    public function test_http_vendor_sees_only_its_approved_workspace_and_cannot_select_the_seller_in_the_body(): void
    {
        $this->asVendor();
        $command = $this->command(['allocations' => $this->rows(), 'vendor_id' => $this->seller->vendor_id]);
        $url = '/api/vendor/v1/shipping/orders/'.$this->order->id.'/packing';
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->postJson($url.'/save', $command)
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        TenantVendor::query()->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->seller->vendor_id)
            ->update(['status' => TenantVendorStatus::SUSPENDED]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_confirmed_packing_blocks_new_vendor_parcels_and_reopening_restores_creation(): void
    {
        $this->asVendor();
        $this->saved();
        $this->packing->seal($this->order->id, $this->command());
        $shipments = app(ShipmentServiceInterface::class);
        try {
            $shipments->createForVendor($this->tenant->id, $this->seller->vendor_id, ['order_id' => $this->order->id]);
            self::fail('A new parcel must not appear behind a confirmed manifest.');
        } catch (ValidationException) {
            self::assertSame(2, Shipment::count());
        }
        $this->packing->reopen($this->order->id, $this->command());
        $created = $shipments->createForVendor($this->tenant->id, $this->seller->vendor_id, ['order_id' => $this->order->id]);
        self::assertSame($this->seller->vendor_id, $created->vendor_id);
        self::assertFalse($this->packing->state($this->order->id)['complete']);
    }

    public function test_voided_parcels_cannot_receive_manual_events_tracking_or_status_updates(): void
    {
        $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id]));
        $shipments = app(ShipmentServiceInterface::class);
        $commands = [fn () => $shipments->addEvent($this->tenant->id, $this->second->id, ['status' => 6]),
            fn () => $shipments->addTracking($this->tenant->id, $this->second->id, ['tracking_number' => 'SHOULD-NOT-SAVE']),
            fn () => $shipments->updateForTenant($this->tenant->id, $this->second->id, ['status' => 6]),
            fn () => $shipments->addEventForVendor($this->tenant->id, $this->seller->vendor_id, $this->second->id, ['status' => 6]),
            fn () => $shipments->addTrackingForVendor($this->tenant->id, $this->seller->vendor_id, $this->second->id, ['tracking_number' => 'SHOULD-NOT-SAVE'])];
        foreach ($commands as $command) {
            try {
                $command();
                self::fail('A voided parcel cannot be revived by manual tracking.');
            } catch (ValidationException) {
                self::assertSame(ShipmentStatus::PENDING, $this->second->fresh()->status);
                self::assertNull($this->second->fresh()->tracking_number);
                self::assertSame(0, $this->second->events()->count());
            }
        }
    }

    public function test_a_real_scoped_label_record_prevents_voiding_without_a_provider_call(): void
    {
        $provider = ShippingProvider::create(['name' => 'Synthetic packing provider', 'code' => 'synthetic-packing']);
        ShipmentLabel::create(['tenant_id' => $this->tenant->id, 'shipment_id' => $this->second->id, 'provider_id' => $provider->id]);
        self::assertTrue(app(CarrierBookingEvidenceInterface::class)->hasBooking($this->tenant->id, $this->second->id));
        self::assertFalse(app(CarrierBookingEvidenceInterface::class)->hasBooking($this->tenant->id + 100, $this->second->id));
        $this->expectException(ValidationException::class);
        $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id]));
    }

    public function test_voided_parcels_have_no_new_provider_choices_and_cannot_be_locked_for_label_purchase(): void
    {
        $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id]));
        self::assertCount(0, app(ShipmentLabelServiceInterface::class)->availableProvidersForShipment($this->tenant->id, $this->second->id));
        $this->expectException(ModelNotFoundException::class);
        app(ShipmentLabelRepository::class)->lockShipmentForWrite($this->tenant->id, $this->second->id, 1);
    }

    public function test_tenant_parcel_creation_uses_the_orders_frozen_seller_and_rejects_body_ownership(): void
    {
        $shipments = app(ShipmentServiceInterface::class);
        $created = $shipments->createForTenant($this->tenant->id, ['order_id' => $this->order->id]);
        self::assertSame($this->order->vendor_id, $created->vendor_id);
        $this->postJson('/api/tenant/v1/shipments', ['order_id' => $this->order->id, 'vendor_id' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
    }

    public function test_http_tenant_can_create_a_parcel_for_its_own_store_owned_order(): void
    {
        $own = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'user_id' => null,
            'vendor_id' => null, 'currency_id' => $this->order->currency_id]);
        $this->postJson('/api/tenant/v1/shipments', ['order_id' => $own->id])->assertCreated()
            ->assertJsonPath('data.order_id', $own->id)->assertJsonPath('data.vendor_id', null);
    }

    public function test_buyer_tracking_identifies_a_voided_parcel_without_disclosing_the_operator_explanation(): void
    {
        $reason = 'Synthetic operator-only packing explanation for an unused parcel.';
        $this->packing->voidParcel($this->order->id, $this->command(['shipment_id' => $this->second->id, 'message' => $reason]));
        $resource = new ShipmentResource($this->second->fresh());
        $view = $resource->resolve(Request::create('/'));
        self::assertSame(1, $view['is_voided']);
        self::assertNotNull($view['voided_at']);
        self::assertArrayNotHasKey('voided_reason', $view);
        self::assertStringNotContainsString($reason, json_encode($view, JSON_THROW_ON_ERROR));
        $this->asVendor();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->getJson('/api/vendor/v1/shipments/'.$this->second->id)
            ->assertOk()->assertJsonPath('data.is_voided', 1)->assertJsonPath('data.voided_reason', $reason);
    }
}
