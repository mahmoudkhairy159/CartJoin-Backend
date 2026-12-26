<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Listeners\IssueCreditNoteOnRefundSettled;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderAmendmentShippingReadInterface;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Jobs\ReconcileOrderQuantityReductions;
use Modules\Order\App\Models\BuyerOrderChangeRequest;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderQuantityReduction;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Shipping\App\Models\ShipmentFulfillmentManifest;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class BuyerOrderChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private TenantAdmin $reviewer;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'shippingprovider.bosta.enabled' => false]);
        Http::preventStrayRequests();
        Queue::fake();
        $this->tenant = Tenant::factory()->create();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->reviewer = $this->operator($this->tenant, 1);
        $this->currency = Currency::factory()->create();
    }

    public function test_buyer_order_eligibility_reads_shipping_evidence_in_its_own_transaction(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $fixtureTransactionLevel = DB::transactionLevel();
        $shipping = $this->app->make(OrderAmendmentShippingReadInterface::class);
        $shippingRead = $this->createMock(OrderAmendmentShippingReadInterface::class);
        $shippingRead->expects($this->once())
            ->method('hasSealedPackingOrActiveBooking')
            ->willReturnCallback(function (Order $checkedOrder) use ($order, $fixtureTransactionLevel, $shipping): bool {
                $this->assertTrue($checkedOrder->is($order));
                $this->assertGreaterThan($fixtureTransactionLevel, DB::transactionLevel());

                return $shipping->hasSealedPackingOrActiveBooking($checkedOrder);
            });
        $this->app->instance(OrderAmendmentShippingReadInterface::class, $shippingRead);

        $this->asBuyer();
        $this->getJson($this->buyerUrl($invoice, $order))->assertOk()
            ->assertJsonPath('data.eligible_items.0', ['order_item_id' => $item->id, 'max_quantity' => 2]);

        $this->assertSame($fixtureTransactionLevel, DB::transactionLevel());
        Http::assertNothingSent();
    }

    public function test_submit_replay_and_buyer_history_leave_payment_and_order_unchanged(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $url = $this->buyerUrl($invoice, $order);
        $command = $this->requestFor($item);
        $this->asBuyer();
        $this->getJson($url)->assertOk()->assertJsonPath('data.eligible_items.0', ['order_item_id' => $item->id, 'max_quantity' => 2]);
        $id = $this->postJson($url, $command)->assertCreated()
            ->assertJsonPath('data.decision', 'pending')->assertJsonPath('data.amendment', null)
            ->assertJsonPath('data.order_number', $order->order_number)
            ->assertJsonMissingPath('data.request_key')->assertJsonMissingPath('data.amendment_key')->json('data.id');
        $this->postJson($url, $command)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($url, [...$command, 'quantity' => 2])->assertConflict();
        [, $sibling, $siblingItem] = $this->purchase(invoice: $invoice);
        $this->postJson($this->buyerUrl($invoice, $sibling), [...$command, 'order_item_id' => $siblingItem->id])->assertConflict();
        $this->getJson('/api/user/v1/order-change-requests?page=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.invoice_id', $invoice->id)->assertJsonPath('data.items.0.order_id', $order->id);
        $this->assertSame(3, $item->fresh()->quantity);
        $this->assertDatabaseCount('buyer_order_change_requests', 1);
        $this->assertDatabaseCount('refunds', 0);
        $this->assertDatabaseCount('order_quantity_reductions', 0);
        Http::assertNothingSent();
    }

    public function test_change_request_pages_validate_within_the_authorized_order(): void
    {
        [$invoice, $order] = $this->purchase();
        [$other] = $this->purchase();
        $this->asBuyer();
        $this->getJson($this->buyerUrl($other, $order).'?page[]=1')->assertNotFound();
        foreach (['/api/user/v1/order-change-requests', $this->buyerUrl($invoice, $order)] as $url) {
            $this->getJson($url.'?page[]=1')->assertUnprocessable()
                ->assertJsonPath('success', false)->assertJsonValidationErrors('page');
            $this->getJson($url.'?page=2')->assertOk()->assertJsonPath('data.pagination.current_page', 2);
        }
        $this->asStaff($this->operator(Tenant::factory()->create(), 1));
        $this->getJson($this->staffUrl($order).'?page=0')->assertNotFound();
        $this->asStaff();
        $this->getJson($this->staffUrl($order).'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($this->staffUrl($order).'?page=2')->assertOk()->assertJsonPath('data.pagination.current_page', 2);
    }

    public function test_staff_cancellation_preserves_scope_and_validates_before_transition(): void
    {
        [, $order] = $this->purchase(paid: false);
        $url = "/api/tenant/v1/orders/{$order->id}/cancel";
        $payload = ['reason' => ['bad']];
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->asStaff($this->operator($this->tenant, 2));
        $this->postJson($url, $payload)->assertForbidden();
        $this->asStaff($this->operator(Tenant::factory()->create(), 1));
        $this->postJson($url, $payload)->assertNotFound();
        $this->asStaff();
        $this->postJson("/api/tenant/v1/orders/{$order->id}x/cancel")->assertNotFound();
        foreach ([['bad'], str_repeat('a', 1001)] as $invalid) {
            $this->postJson($url, ['reason' => $invalid])->assertUnprocessable()
                ->assertJsonPath('success', false)->assertJsonValidationErrors('reason');
            self::assertSame($order->status, $order->fresh()->status);
        }

        $this->postJson("/api/tenant/v1/orders/0{$order->id}/cancel", ['reason' => null])->assertOk();
        self::assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
    }

    public function test_wallet_retry_requires_order_update_permission_scope_and_current_attempt(): void
    {
        [, $order] = $this->purchase();
        $order->forceFill(['payment_status' => PaymentStatus::PAID, 'wallet_total' => '7.50',
            'settlement_review_at' => now(), 'settlement_completed_at' => null, 'wallet_settlement_attempts' => 1,
            'wallet_settlement_blocked_at' => now()])->save();
        $url = "/api/tenant/v1/orders/{$order->id}/wallet-settlement/retry";
        $input = ['expected_attempts' => 1, 'reason' => 'Verified the tender evidence'];
        $this->postJson($url, $input)->assertUnauthorized();
        $this->asStaff($this->operator($this->tenant, 2));
        $this->postJson($url, $input)->assertForbidden();
        $this->asStaff($this->operator(Tenant::factory()->create(), 1));
        $this->postJson($url, $input)->assertNotFound();
        $this->asStaff();
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['expected_attempts', 'reason']);
        $this->postJson($url, [...$input, 'expected_attempts' => 0])->assertConflict();
        $this->postJson($url, $input)->assertAccepted()->assertJsonPath('data.wallet_settlement_blocked_at', null);
        $this->postJson($url, $input)->assertConflict();
    }

    public function test_scope_validation_and_permissions_cover_both_surfaces(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        [$otherInvoice, $otherOrder, $otherItem] = $this->purchase();
        $url = $this->buyerUrl($invoice, $order);
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->getJson($url)->assertUnauthorized();
        $this->getJson('/api/user/v1/order-change-requests')->assertUnauthorized();
        $this->getJson($this->staffUrl($order))->assertUnauthorized();

        $this->asBuyer();
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['request_key', 'version', 'order_item_id', 'quantity', 'reason']);
        $this->postJson($url, [...$this->requestFor($item), 'tenant_id' => 42])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->postJson($url, $this->requestFor($otherItem))->assertNotFound();
        $this->getJson($this->buyerUrl($otherInvoice, $order))->assertNotFound();
        $id = $this->postJson($url, $this->requestFor($item))->assertCreated()->json('data.id');

        $this->asBuyer(User::factory()->create(['tenant_id' => $this->tenant->id]));
        $this->getJson('/api/user/v1/order-change-requests')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $this->requestFor($item))->assertNotFound();

        $otherTenant = Tenant::factory()->create();
        $this->asBuyer(tenant: $otherTenant);
        $this->getJson($url)->assertNotFound();

        $this->asStaff($this->operator($this->tenant, 2));
        $this->getJson($this->staffUrl($order))->assertForbidden();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'approve'])->assertForbidden();
        $this->asStaff($this->operator($otherTenant, 1));
        $this->getJson($this->staffUrl($order))->assertNotFound();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'approve'])->assertNotFound();

        $this->asStaff();
        $this->postJson($this->staffUrl($otherOrder, $id), ['revision' => 1, 'decision' => 'approve'])->assertNotFound();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'decline'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($this->staffUrl($order, $id), ['revision' => 2, 'decision' => 'approve'])->assertConflict();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'decline', 'reason' => 'The buyer confirmed no change is needed.'])
            ->assertOk()->assertJsonPath('data.decision', 'declined')->assertJsonPath('data.amendment', null);
        $this->assertDatabaseCount('order_quantity_reductions', 0);
    }

    public function test_two_approved_attempts_cannot_remove_overlapping_quantities(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $this->asBuyer();
        $first = $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item, 2))->assertCreated()->json('data.id');
        $second = $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item, 2))->assertCreated()->json('data.id');

        $this->asStaff();
        $approve = ['revision' => 1, 'decision' => 'approve'];
        $reductionId = $this->postJson($this->staffUrl($order, $first), $approve)->assertOk()
            ->assertJsonPath('data.decision', 'approved')->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.amendment.status', 'pending')->assertJsonPath('data.amendment.refund_status', 'not_started')
            ->json('data.amendment.id');
        $this->postJson($this->staffUrl($order, $first), $approve)->assertOk()->assertJsonPath('data.amendment.id', $reductionId);
        $this->postJson($this->staffUrl($order, $second), $approve)->assertConflict();
        $this->assertSame(0, (int) $item->fresh()->refunded_qty);

        DB::table('order_items')->where('id', $item->id)->update(['refunded_qty' => 2]);
        OrderQuantityReduction::whereKey($reductionId)->update(['status' => OrderQuantityReductionStatus::SETTLED->value]);
        $this->postJson($this->staffUrl($order, $second), $approve)->assertUnprocessable();
        $this->getJson($this->staffUrl($order))->assertOk()->assertJsonPath('data.items.0.decision', 'pending');
        $this->assertDatabaseCount('order_quantity_reductions', 1);
    }

    public function test_sibling_orders_have_separate_reviews_and_effective_refund_outcomes(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        [, $sibling, $siblingItem] = $this->purchase(invoice: $invoice);
        $this->asBuyer();
        $first = $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertCreated()->json('data.id');
        $second = $this->postJson($this->buyerUrl($invoice, $sibling), $this->requestFor($siblingItem))->assertCreated()->json('data.id');
        $this->asStaff();
        $approve = ['revision' => 1, 'decision' => 'approve'];
        $reductionId = $this->postJson($this->staffUrl($order, $first), $approve)->assertOk()->json('data.amendment.id');
        $this->postJson($this->staffUrl($sibling, $second), $approve)->assertOk()->assertJsonPath('data.order_id', $sibling->id);

        $refundCommand = RefundCommand::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'idempotency_key' => 'change-test-'.Str::uuid(),
            'source_type' => 'order_quantity_reduction', 'source_id' => $reductionId,
        ]);
        $settled = $this->refundLeg($order, $refundCommand, RefundStatus::SUCCEEDED);
        $failed = $this->refundLeg($order, $refundCommand, RefundStatus::FAILED);
        $this->asBuyer();
        $url = $this->buyerUrl($invoice, $order);
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.decision', 'approved')
            ->assertJsonPath('data.items.0.amendment.refund_status', 'attention')
            ->assertJsonPath('data.items.0.amendment.refund_counts', ['total' => 2, 'settled' => 1, 'failed' => 1]);
        $this->refundLeg($order, $refundCommand, RefundStatus::MANUAL_PENDING, $failed);
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.amendment.refund_status', 'partial')
            ->assertJsonPath('data.items.0.amendment.refund_counts', ['total' => 2, 'settled' => 1, 'failed' => 0]);
        $this->getJson($this->buyerUrl($invoice, $sibling))->assertOk()->assertJsonPath('data.items.0.amendment.refund_status', 'not_started');
        $this->assertSame(RefundStatus::SUCCEEDED, $settled->fresh()->status);
    }

    public function test_a_refused_review_rolls_back_the_financial_command_before_retry(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $this->asBuyer();
        $requestId = $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertCreated()->json('data.id');
        $this->asStaff();
        $url = $this->staffUrl($order, $requestId);
        $review = ['revision' => 1, 'decision' => 'approve'];
        // QueueFake records pushes immediately, even for a rolled-back afterCommit job.
        config(['queue.default' => 'database', 'queue.connections.database.connection' => config('database.default')]);
        Queue::except([ReconcileOrderQuantityReductions::class]);
        $attempts = 0;
        BuyerOrderChangeRequest::updating(static function () use (&$attempts): bool {
            return ++$attempts > 1;
        });

        $this->postJson($url, $review)->assertStatus(500);
        $this->assertSame(1, $attempts);
        $this->assertDatabaseHas('buyer_order_change_requests', ['id' => $requestId, 'decision' => 1, 'quantity_reduction_id' => null]);
        $this->assertDatabaseCount('order_quantity_reductions', 0);
        $this->assertDatabaseCount('jobs', 0);

        $id = $this->postJson($url, $review)->assertOk()->json('data.amendment.id');
        $this->assertDatabaseHas('buyer_order_change_requests', ['id' => $requestId, 'quantity_reduction_id' => $id]);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'critical']);
        $this->assertDatabaseCount('order_quantity_reductions', 1);
    }

    public function test_approved_buyer_request_reaches_settlement_credit_note_and_stock_once(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $location = InventoryLocation::create([
            'tenant_id' => $this->tenant->id, 'code' => 'BUYER-CHANGE',
            'type' => InventoryLocationType::WAREHOUSE, 'is_active' => true,
        ]);
        $stock = ['tenant_id' => $this->tenant->id, 'variant_id' => $item->variant_id, 'location_id' => $location->id];
        $balance = InventoryBalance::create([...$stock, 'on_hand' => 5, 'reserved' => 0]);
        $reservation = InventoryReservation::create([
            ...$stock, 'referenceable_type' => $order->getMorphClass(), 'referenceable_id' => $order->id,
            'quantity' => 3, 'expires_at' => now()->addHour(), 'status' => InventoryReservationStatus::CONFIRMED,
        ]);

        $this->asBuyer();
        $buyerUrl = $this->buyerUrl($invoice, $order);
        $requestId = $this->postJson($buyerUrl, $this->requestFor($item))->assertCreated()->json('data.id');
        $this->asStaff();
        $job = new ReconcileOrderQuantityReductions($this->tenant->id, $this->postJson(
            $this->staffUrl($order, $requestId), ['revision' => 1, 'decision' => 'approve'],
        )->assertOk()->json('data.amendment.id'));
        app()->call([$job, 'handle']);
        $refund = Refund::where('tenant_id', $this->tenant->id)->where('order_id', $order->id)->sole();
        $this->assertSame(RefundStatus::MANUAL_PENDING, $refund->status);
        $this->assertSame('10.00', $refund->amount);
        $this->assertSame(5, $balance->fresh()->on_hand);

        $this->asStaff($this->operator($this->tenant, 1));
        $this->postJson("/api/tenant/v1/refunds/{$refund->id}/settle", [
            'settlement_reference' => 'buyer-change-refund',
        ])->assertOk();
        $event = new RefundSucceeded($refund->fresh());
        $creditNoteListener = app(IssueCreditNoteOnRefundSettled::class);
        $creditNoteListener->handle($event);
        $creditNoteListener->handle($event);
        $creditNote = CreditNote::query()->where('tenant_id', $this->tenant->id)->where('refund_id', $refund->id)->sole();
        $this->assertSame('10.00', $creditNote->grand_total);
        $this->assertSame(1, $creditNote->sequence_ordinal);

        $this->travel(6)->minutes();
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $this->assertSame(6, $balance->fresh()->on_hand);
        $this->assertSame(1, (int) $item->fresh()->refunded_qty);
        $this->assertDatabaseHas('inventory_reservation_compensations', [
            'reservation_id' => $reservation->id, 'operation_key' => 'order-quantity-reduction:'.$job->receiptId, 'quantity' => 1,
        ]);
        $this->assertDatabaseCount('refunds', 1);
        $this->asBuyer();
        $this->getJson($buyerUrl)->assertOk()->assertJsonPath('data.items.0.decision', 'approved')
            ->assertJsonPath('data.items.0.amendment.status', 'settled')->assertJsonPath('data.items.0.amendment.refund_status', 'settled');

        $audit = app(InvoiceSequenceAuditInterface::class);
        $audit->refresh($this->tenant->id);
        $sequence = collect($audit->integrity($this->tenant->id))->sole('series', InvoiceSeries::CREDIT_NOTE->value);
        $this->assertFalse($sequence['gap']);
        $this->assertSame(1, $sequence['issued_count']);
        Http::assertNothingSent();
    }

    public function test_last_line_unpaid_and_post_handoff_are_ineligible(): void
    {
        [$invoice, $order, $item] = $this->purchase(quantity: 1);
        $this->asBuyer();
        $this->getJson($this->buyerUrl($invoice, $order))->assertOk()->assertJsonCount(0, 'data.eligible_items');
        $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertUnprocessable();

        [$invoice, $order, $item] = $this->purchase(paid: false);
        $this->getJson($this->buyerUrl($invoice, $order))->assertOk()->assertJsonCount(0, 'data.eligible_items');
        $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertConflict();

        [$invoice, $order, $item] = $this->purchase();
        $id = $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertCreated()->json('data.id');
        $shipment = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'status' => 1]);
        ShipmentFulfillmentEvidence::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'shipment_id' => $shipment->id, 'source' => ShipmentEvidenceSource::STORE_CONFIRMATION,
            'source_reference' => 'synthetic handoff', 'source_key' => str_repeat('a', 64), 'payload_hash' => str_repeat('b', 64),
            'status' => ShipmentStatus::DISPATCHED, 'recorded_at' => now()]);
        $this->assertSame(OrderStatus::CONFIRMED, $order->fresh()->status);
        $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertConflict();
        $this->asStaff();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'approve'])->assertConflict()->assertJsonPath('message', __('order::amendments.not-editable'));

        $order->forceFill(['status' => OrderStatus::SHIPPED, 'shipping_status' => ShippingStatus::SHIPPED])->save();
        $this->asBuyer();
        $this->postJson($this->buyerUrl($invoice, $order), $this->requestFor($item))->assertConflict();
        $this->assertDatabaseHas('buyer_order_change_requests', ['id' => $id, 'decision' => 1, 'quantity_reduction_id' => null]);
        $this->assertDatabaseCount('order_quantity_reductions', 0);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_incomplete_frozen_pricing_keeps_saved_intent_visible_and_blocks_approval(): void
    {
        [$invoice, $order, $item] = $this->purchase();
        $this->asBuyer();
        $url = $this->buyerUrl($invoice, $order);
        $id = $this->postJson($url, $this->requestFor($item))->assertCreated()->json('data.id');
        DB::table('orders')->where('id', $order->id)->update(['pricing_snapshot_version' => 3]);

        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.id', $id)->assertJsonCount(0, 'data.eligible_items');
        $this->asStaff();
        $this->postJson($this->staffUrl($order, $id), ['revision' => 1, 'decision' => 'approve'])->assertConflict()
            ->assertJsonPath('message', __('order::buyer-requests.pricing-review-needed'));
        $this->assertDatabaseHas('buyer_order_change_requests', ['id' => $id, 'decision' => 1, 'quantity_reduction_id' => null]);
        $this->assertDatabaseCount('order_quantity_reductions', 0);
    }

    public function test_sealed_packing_and_retained_carrier_booking_block_staff_approval(): void
    {
        [$invoice, $sealed, $item] = $this->purchase();
        [, $booked, $bookedItem] = $this->purchase(invoice: $invoice);
        $this->asBuyer();
        $sealedId = $this->postJson($this->buyerUrl($invoice, $sealed), $this->requestFor($item))->assertCreated()->json('data.id');
        $bookedId = $this->postJson($this->buyerUrl($invoice, $booked), $this->requestFor($bookedItem))->assertCreated()->json('data.id');
        ShipmentFulfillmentManifest::create(['tenant_id' => $this->tenant->id, 'order_id' => $sealed->id,
            'status' => PackingManifestState::SEALED, 'revision' => 1, 'sealed_at' => now()]);
        $shipment = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $booked->id, 'status' => 1]);
        $provider = ShippingProvider::create(['code' => 'bosta', 'name' => 'Bosta', 'status' => 1]);
        BostaBooking::create(['tenant_id' => $this->tenant->id, 'shipment_id' => $shipment->id, 'provider_id' => $provider->id,
            'binding_id' => 1, 'actor_id' => $this->reviewer->id, 'reference' => (string) Str::uuid(),
            'district_id' => 'synthetic', 'parcel_size' => 'SMALL', 'seal_fingerprint' => str_repeat('a', 64),
            'cod_due' => '0.00', 'status' => BostaBookingStatus::QUEUED]);
        $this->asStaff();
        $approve = ['revision' => 1, 'decision' => 'approve'];
        $this->postJson($this->staffUrl($sealed, $sealedId), $approve)->assertConflict();
        $this->postJson($this->staffUrl($booked, $bookedId), $approve)->assertConflict();
        $this->assertDatabaseCount('order_quantity_reductions', 0);
        Http::assertNothingSent();
    }

    private function purchase(int $quantity = 3, bool $paid = true, ?Invoice $invoice = null): array
    {
        $total = bcmul('10.00', (string) $quantity, 2);
        $invoice ??= Invoice::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'invoice_number' => 'BUYER-'.Str::uuid(), 'currency_id' => $this->currency->id,
            'subtotal' => $total, 'grand_total' => $total, 'status' => $paid ? InvoiceStatus::PAID : InvoiceStatus::ISSUED,
        ]);
        $order = Order::factory()->confirmed()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id, 'invoice_id' => $invoice->id,
            'currency_id' => $this->currency->id, 'subtotal' => $total, 'grand_total' => $total,
            'tax_total' => '0.00', 'shipping_total' => '0.00',
            'payment_status' => $paid ? PaymentStatus::PAID : PaymentStatus::PENDING,
            'settlement_completed_at' => $paid ? now() : null,
        ]);
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'tenant_id' => $this->tenant->id]);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'product_id' => $product->id, 'variant_id' => $variant->id, 'quantity' => $quantity,
            'unit_price' => '10.00', 'tax_amount' => '0.00', 'line_total' => $total]);
        if ($paid) {
            Payment::factory()->paid()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
                'currency_id' => $this->currency->id, 'amount' => $total]);
        }

        return [$invoice, $order, $item];
    }

    private function refundLeg(Order $order, RefundCommand $command, RefundStatus $status, ?Refund $predecessor = null): Refund
    {
        return Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'payment_id' => $order->payments()->value('id'), 'currency_id' => $this->currency->id, 'amount' => '5.00',
            'refund_command_id' => $command->id, 'status' => $status, 'retry_of_refund_id' => $predecessor?->id]);
    }

    private function operator(Tenant $tenant, int $permissionType): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => $permissionType]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }

    private function asBuyer(?User $buyer = null, ?Tenant $tenant = null): void
    {
        $this->actingAs($buyer ?? $this->buyer, 'user-api')->withHeader('X-Tenant-ID', (string) ($tenant ?? $this->tenant)->id);
    }

    private function asStaff(?TenantAdmin $staff = null): void
    {
        $this->actingAs($staff ?? $this->reviewer, 'tenant-api')->flushHeaders();
    }

    private function buyerUrl(Invoice $invoice, Order $order): string
    {
        return "/api/user/v1/invoices/{$invoice->id}/orders/{$order->id}/change-requests";
    }

    private function staffUrl(Order $order, ?int $id = null): string
    {
        $url = "/api/tenant/v1/orders/{$order->id}/buyer-change-requests";

        return $id === null ? $url : "$url/$id/review";
    }

    private function requestFor(OrderItem $item, int $quantity = 1): array
    {
        return ['version' => 1, 'request_key' => (string) Str::uuid(), 'order_item_id' => $item->id,
            'quantity' => $quantity, 'reason' => 'I need fewer units.'];
    }
}
