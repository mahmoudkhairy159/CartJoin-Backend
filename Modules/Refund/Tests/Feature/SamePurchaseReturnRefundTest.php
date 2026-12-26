<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Area\App\Models\Country;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\CheckoutSessionInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Jobs\ReconcileReturnRefunds;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SamePurchaseReturnRefundTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('s3');

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = $this->tenant->id;
        $this->within(Surface::CUSTOMER);
        $this->user = User::factory()->create(['tenant_id' => null]);
        $this->userId = $this->user->id;
        $this->actingAs($this->user, 'user-api');
        app(TenantCustomerServiceInterface::class)->ensureRelationship($this->user);
        config([
            'payment.test_adapter_enabled' => true,
            'shipping.auto_fulfillment_enabled' => true,
            'shipping.auto_fulfillment_tenant_ids' => [$this->tenantId],
        ]);
        self::assertTrue(TestPaymobGateway::enabled());
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function within(Surface $surface, ?Tenant $tenant = null): void
    {
        auth()->forgetGuards();
        $context = app(TenantContextInterface::class);
        $context->end();
        $context->initialize($tenant ?? $this->tenant, $surface, Origin::UNIT_OF_WORK);
    }

    private function checkoutOnce(Currency $currency, int $variantId): Invoice
    {
        PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        $zone = ShippingZone::create(['tenant_id' => $this->tenantId, 'is_active' => 1, 'en' => ['name' => 'Test zone']]);
        $country = Country::create([
            'code' => 'EG', 'timezone' => 'Africa/Cairo', 'latitude' => 30, 'longitude' => 31, 'currency_id' => $currency->id,
        ]);
        $zone->regions()->create(['regionable_type' => Country::class, 'regionable_id' => $country->id]);
        $method = ShippingMethod::create([
            'tenant_id' => $this->tenantId, 'shipping_zone_id' => $zone->id, 'type' => ShippingMethodType::FREE,
            'is_active' => 1, 'en' => ['name' => 'Test shipping'],
        ]);

        $carts = app(CartServiceInterface::class);
        $cart = $carts->getOrCreateForUser($this->userId, $this->tenantId);
        $carts->addItem($cart, $variantId, 2);
        $data = $this->validCheckoutData(true);
        $quote = $carts->estimateShipping($cart->fresh(), $data['shipping_address'])[0]['quote'];
        $basket = ['purchase_cycle' => $quote['purchase_cycle'], 'basket_version' => $quote['basket_version']];
        $session = app(CheckoutSessionInterface::class)->start($this->tenantId, $this->userId, null, (string) Str::uuid(), $basket);
        $data = [
            ...$data, ...$basket, 'shipping_method_id' => $method->id, 'payment_method' => 'paymob',
            'checkout_id' => $session['checkout_id'], 'quote_revision' => $quote['revision'],
            'tender_revision' => $quote['tender_revision'], 'wallet_hold_public_id' => null,
            'quoted_external_payment_due' => $quote['external_payment_due'],
        ];

        $checkout = app(CheckoutServiceInterface::class);
        $key = (string) Str::uuid();
        $out = $checkout->checkout($this->userId, $this->tenantId, $key, $data);
        self::assertTrue($out->created);
        self::assertTrue($out->payment->isTest);
        $replay = $checkout->checkout($this->userId, $this->tenantId, $key, $data);
        self::assertFalse($replay->created);
        self::assertSame($out->invoice->id, $replay->invoice->id);

        self::assertSame($out->payment->paymentId, $out->invoice->payments()->sole()->id);

        return $out->invoice->fresh();
    }

    private function confirmPayment(Payment $payment, User $other): void
    {
        $adapter = app(TestPaymentServiceInterface::class);
        try {
            $adapter->simulate($payment->id, $other->id, (string) Str::uuid(), 'succeeded');
            self::fail('A different buyer could pay this invoice.');
        } catch (ModelNotFoundException) {
            self::assertSame(PaymentStatus::PENDING, $payment->refresh()->status);
        }
        $paid = (string) Str::uuid();
        $adapter->simulate($payment->id, $this->userId, $paid, 'succeeded');
        $adapter->simulate($payment->id, $this->userId, $paid, 'succeeded');
        $event = PaymentEvent::where('event_type', 'test.payment.succeeded')->sole();
        self::assertSame($paid, $event->provider_event_id);
        self::assertSame(1, $event->processed);
        self::assertSame(PaymentStatus::PAID, $payment->refresh()->status);
    }

    private function requestAndRestockReturn(Order $order, TenantAdmin $operator): ReturnRequest
    {
        $progress = app(ShipmentServiceInterface::class)->progressForUserOrder($this->userId, $order->id);
        self::assertTrue($progress['all_delivered']);
        self::assertSame(2, $progress['delivered_quantity']);
        $returns = app(ReturnServiceInterface::class);
        $lines = [['order_item_id' => $order->items()->sole()->id, 'quantity' => 2]];
        $return = $returns->create($order, $lines, $this->userId, $this->tenantId);
        self::assertSame($this->userId, $return->user_id);
        self::assertSame($this->tenantId, $return->tenant_id);
        self::assertSame($order->id, $return->order_id);

        $this->within(Surface::TENANT_ADMIN);
        $this->actingAs($operator, 'tenant-api');
        $returns->approve($return, $operator);
        $returns->markReceived($return->fresh(), [[
            'return_item_id' => $return->items()->sole()->id, 'quantity_received' => 2,
            'condition' => ReturnItemCondition::GOOD->value, 'restock' => true,
        ]], $operator);
        $returns->restock($return->fresh(), $operator);
        $returns->restock($return->fresh(), $operator);

        return $return->refresh();
    }

    private function packAndDeliver(Order $order): void
    {
        $shipment = app(ShipmentServiceInterface::class)->createForTenant($this->tenantId, [
            'order_id' => $order->id, 'carrier' => 'Local pickup', 'idempotency_key' => (string) Str::uuid(),
        ]);
        $packing = app(PackingManifestServiceInterface::class);
        $command = function (array $extra = []) use ($packing, $order): array {
            $state = $packing->state($order->id);

            return [
                'idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'],
                'content_fingerprint' => $state['content_fingerprint'],
                'message' => 'Inspected the two purchased items in the local parcel.', ...$extra,
            ];
        };
        $packing->save($order->id, $command(['allocations' => [[
            'shipment_id' => $shipment->id, 'order_item_id' => $order->items()->sole()->id, 'quantity' => 2,
        ]]]));
        $packing->seal($order->id, $command());

        // Record the operator's manual confirmation, without a carrier booking.
        $delivery = $command([
            'shipment_id' => $shipment->id, 'physical_status' => ShipmentStatus::DELIVERED->value,
            'occurred_at' => now()->toIso8601String(), 'is_test' => false,
        ]);
        $receipt = $packing->confirmPhysical($order->id, $delivery);
        $replay = $packing->confirmPhysical($order->id, $delivery);
        self::assertTrue($replay['replayed']);
        self::assertSame($receipt['confirmation_id'], $replay['confirmation_id']);
        $projection = app(FulfillmentProjectionInterface::class);
        $projection->project($this->tenantId, $order->id);
        $projection->project($this->tenantId, $order->id);
        self::assertSame(OrderStatus::DELIVERED, $order->refresh()->status);
        self::assertSame(3, OrderFulfillmentReceipt::where('order_id', $order->id)->count());
    }

    public function test_one_purchase_is_paid_fulfilled_returned_and_refunded_once(): void
    {
        $currency = Currency::factory()->create(['code' => 'EGP', 'symbol' => 'EGP']);
        TenantSetting::query()->where('tenant_id', $this->tenantId)->firstOrFail()->update([
            'currency_id' => $currency->id, 'vendor_marketplace_enabled' => 1,
        ]);
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        $variant = $this->createActiveVariant($vendor->id);
        $variant->product->update(['is_returnable' => 1]);
        $variant->update(['price' => '50.00']);
        $balance = app(InventoryServiceInterface::class)->initBalance($variant, null, $this->tenantId);
        $balance->update(['on_hand' => 10]);

        $invoice = $this->checkoutOnce($currency, $variant->id);
        $order = $invoice->orders()->sole();
        self::assertSame($variant->id, $order->items()->sole()->variant_id);
        $payment = $invoice->payments()->sole();

        self::assertNull($payment->order_id);
        self::assertSame($vendor->id, $order->vendor_id);
        self::assertSame($this->userId, $invoice->user_id);
        self::assertSame($this->userId, $order->user_id);
        foreach ([$invoice, $order, $payment] as $record) {
            self::assertSame($this->tenantId, $record->tenant_id);
            self::assertSame($currency->id, $record->currency_id);
        }
        self::assertSame('100.00', $invoice->grand_total);
        self::assertSame('100.00', $payment->amount);
        $reservation = InventoryReservation::where('variant_id', $variant->id)->sole();
        self::assertSame($order->id, $reservation->referenceable_id);
        self::assertSame(InventoryReservationStatus::ACTIVE, $reservation->status);
        self::assertSame(2, $balance->refresh()->reserved);
        self::assertSame(10, $balance->on_hand);

        $other = User::factory()->create(['tenant_id' => null]);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($other);
        $invoices = app(InvoiceServiceInterface::class);
        self::assertNull($invoices->findForUser($other->id, $this->tenantId, $invoice->id));
        $secondTenant = Tenant::factory()->create();
        $this->within(Surface::CUSTOMER, $secondTenant);
        $this->actingAs($this->user, 'user-api');
        app(TenantCustomerServiceInterface::class)->ensureRelationship($this->user);
        self::assertNull($invoices->findForUser($this->userId, $secondTenant->id, $invoice->id));
        try {
            app(TestPaymentServiceInterface::class)->simulate($payment->id, $this->userId, (string) Str::uuid(), 'succeeded');
            self::fail('A buyer could confirm payment from a different tenant.');
        } catch (ModelNotFoundException) {
            self::assertSame(0, PaymentEvent::where('event_type', 'test.payment.succeeded')->count());
        }
        $this->within(Surface::CUSTOMER);
        $this->actingAs($this->user, 'user-api');
        self::assertSame(PaymentStatus::PENDING, $payment->refresh()->status);
        $this->confirmPayment($payment, $other);
        self::assertSame(InvoiceStatus::PAID, $invoice->refresh()->status);
        self::assertSame(OrderStatus::CONFIRMED, $order->refresh()->status);
        self::assertSame(InventoryReservationStatus::CONFIRMED, $reservation->refresh()->status);
        self::assertSame(0, $balance->refresh()->reserved);
        self::assertSame(8, $balance->on_hand);
        self::assertSame(-2, InventoryMovement::where('variant_id', $variant->id)
            ->where('type', InventoryMovementType::OUT)->sole()->quantity);

        $this->within(Surface::TENANT_ADMIN);
        $role = TenantRole::create(['tenant_id' => $this->tenantId, 'permission_type' => 1]);
        $operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenantId, 'role_id' => $role->id]);
        $this->actingAs($operator, 'tenant-api');
        $this->packAndDeliver($order);

        $this->within(Surface::CUSTOMER);
        $this->actingAs($this->user, 'user-api');
        $return = $this->requestAndRestockReturn($order, $operator);
        self::assertSame(10, $balance->refresh()->on_hand);
        self::assertSame(2, InventoryMovement::where('variant_id', $variant->id)
            ->where('type', InventoryMovementType::RETURN)->sole()->quantity);
        $returns = app(ReturnServiceInterface::class);
        $returns->issueRefund($return->fresh(), ReturnRefundMethod::ORIGINAL_PAYMENT, $operator);
        $refund = $return->refresh()->refunds()->sole();
        self::assertSame(ReturnRefundProgress::PENDING, $return->refund_progress);
        self::assertSame(RefundStatus::PENDING, $refund->status);
        self::assertStringStartsWith('CJTEST-REFUND-', $refund->provider_refund_id);
        self::assertSame($this->tenantId, $refund->tenant_id);
        self::assertSame($order->id, $refund->order_id);
        self::assertSame($payment->id, $refund->payment_id);
        self::assertSame($currency->id, $refund->currency_id);
        self::assertSame('100.00', $refund->amount);

        $this->within(Surface::CUSTOMER);
        $this->actingAs($this->user, 'user-api');
        $adapter = app(TestPaymentServiceInterface::class);
        try {
            $adapter->simulateRefund($payment->id, $refund->id, $other->id, (string) Str::uuid(), 'succeeded');
            self::fail('A different buyer could confirm this refund.');
        } catch (ModelNotFoundException) {
            self::assertSame(RefundStatus::PENDING, $refund->refresh()->status);
        }
        $refunded = (string) Str::uuid();
        $adapter->simulateRefund($payment->id, $refund->id, $this->userId, $refunded, 'succeeded');
        $adapter->simulateRefund($payment->id, $refund->id, $this->userId, $refunded, 'succeeded');
        $event = PaymentEvent::where('event_type', 'test.refund.succeeded')->sole();
        self::assertSame($refunded, $event->provider_event_id);
        self::assertSame(1, $event->processed);
        self::assertSame($refund->id, $event->payload['refund_id']);
        self::assertSame(RefundStatus::SUCCEEDED, $refund->refresh()->status);
        self::assertSame(PaymentStatus::REFUNDED, $payment->refresh()->status);
        self::assertSame('100.00', $payment->refunded_amount);
        self::assertSame('100.00', $order->refresh()->refunded_total);

        // Return settlement is polled on its own schedule after provider confirmation.
        $this->travelTo($return->refresh()->refund_next_attempt_at->addSecond());
        auth()->forgetGuards();
        app(TenantContextInterface::class)->end();
        ReconcileReturnRefunds::dispatchSync($this->tenantId);
        ReconcileReturnRefunds::dispatchSync($this->tenantId);
        $this->within(Surface::CUSTOMER);
        self::assertSame(ReturnStatus::REFUNDED, $return->refresh()->status);
        self::assertSame(ReturnRefundProgress::SETTLED, $return->refund_progress);
        $note = $invoice->creditNotes()->sole();
        self::assertSame($refund->id, $note->refund_id);
        self::assertSame('100.00', $note->grand_total);
        self::assertSame(InvoiceStatus::CREDITED, $invoice->refresh()->status);

        $receipt = $invoices->findForUser($this->userId, $this->tenantId, $invoice->id);
        self::assertSame(InvoiceStatus::CREDITED, $receipt->status);
        self::assertSame(PaymentStatus::REFUNDED, $receipt->payments->sole()->status);
        self::assertSame('EGP', $receipt->payments->sole()->currency->code);
        Http::assertNothingSent();
    }
}
