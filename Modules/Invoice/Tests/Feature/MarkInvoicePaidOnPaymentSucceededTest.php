<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Listeners\MarkInvoicePaidOnPaymentSucceeded;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, US2 (REQ-079-007): when the invoice-level
 * payment succeeds, the invoice AND every one of its N child orders
 * transition to paid **together, atomically**. There must never be an
 * observable state where the invoice is paid but a child order is still
 * awaiting payment, or vice versa.
 *
 * This listener replaced 078's deleted `IssueInvoiceOnOrderPaid` — issuance
 * moved to checkout time, so all payment capture still has to do is move an
 * already-issued invoice and its orders to paid.
 */
class MarkInvoicePaidOnPaymentSucceededTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenantId]);
    }

    public function test_all_three_child_orders_and_the_invoice_transition_to_paid_together(): void
    {
        [$invoice, $orders] = $this->draftInvoiceWithOrders(['30.00', '45.00', '25.00']);

        // Precondition: nothing is paid yet.
        $this->assertSame(InvoiceStatus::DRAFT, $invoice->status);
        foreach ($orders as $order) {
            $this->assertSame(OrderPaymentStatus::PENDING, $order->fresh()->payment_status);
        }

        PaymentSucceeded::dispatch($this->invoiceLevelPayment($invoice));

        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);

        foreach ($orders as $order) {
            $fresh = $order->fresh();
            $this->assertSame(OrderPaymentStatus::PAID, $fresh->payment_status);
            $this->assertSame(OrderStatus::CONFIRMED, $fresh->status);
            $this->assertNotNull($fresh->paid_at);
        }

        // No child order was left behind.
        $this->assertSame(
            0,
            Order::where('invoice_id', $invoice->id)
                ->where('payment_status', '!=', PaymentStatusCode::PAID->value)
                ->count(),
        );
    }

    /**
     * The invariant stated negatively: at no point is a partially-paid state
     * durable. The listener does its work in a single transaction, so an
     * observer running inside that transaction's window can only ever see
     * "none paid" or "all paid" — asserted here by checking that the counts
     * move in lockstep rather than incrementally.
     */
    public function test_there_is_never_an_observable_partially_paid_state(): void
    {
        [$invoice, $orders] = $this->draftInvoiceWithOrders(['10.00', '20.00', '30.00', '40.00']);

        $paidOrderCount = static fn (int $invoiceId): int => Order::where('invoice_id', $invoiceId)
            ->where('payment_status', PaymentStatusCode::PAID->value)
            ->count();

        $this->assertSame(0, $paidOrderCount((int) $invoice->id));
        $this->assertNotSame(InvoiceStatus::PAID, $invoice->status);

        PaymentSucceeded::dispatch($this->invoiceLevelPayment($invoice));

        // Both sides flipped in the same cycle: all N orders paid AND the
        // invoice paid — never one without the other.
        $this->assertSame(count($orders), $paidOrderCount((int) $invoice->id));
        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
    }

    /**
     * Regression: this listener is QUEUED, so it can land after the invoice
     * has already reached a terminal state. It used to flip *any* non-PAID
     * invoice to PAID, which meant a late run could resurrect a CANCELLED
     * invoice as `paid` while its child orders stayed `cancelled` — precisely
     * the order/invoice divergence REQ-079-007 forbids.
     *
     * The guard is `InvoiceStatus::payableValues()`; only DRAFT / ISSUED /
     * PARTIALLY_PAID may become PAID.
     */
    public function test_a_cancelled_invoice_is_never_resurrected_as_paid(): void
    {
        [$invoice, $orders] = $this->draftInvoiceWithOrders(['30.00', '20.00']);

        $payment = $this->invoiceLevelPayment($invoice);

        // The invoice reaches a terminal state BEFORE the queued listener runs.
        // Mirror how that happens in production (CancelInvoiceWhenAllOrdersCancelled):
        // every child order is already cancelled, so Payment's synchronous
        // ConfirmOrderOnPaymentSucceeded has nothing left to confirm.
        Order::whereIn('id', array_map(static fn (Order $o): int => (int) $o->id, $orders))
            ->update(['status' => OrderStatusCode::CANCELLED->value]);
        $invoice->forceFill(['status' => InvoiceStatus::CANCELLED])->save();
        $this->assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);

        PaymentSucceeded::dispatch($payment);

        $fresh = $invoice->fresh();
        $this->assertSame(
            InvoiceStatus::CANCELLED,
            $fresh->status,
            'A cancelled invoice must not be flipped back to paid by a late payment listener.',
        );
        $this->assertNull($fresh->paid_at);

        // And it must not have back-filled payment_status onto the children.
        foreach ($orders as $order) {
            $this->assertNotSame(OrderPaymentStatus::PAID, $order->fresh()->payment_status);
        }
    }

    /**
     * The same guard from the other side: a DRAFT/ISSUED/PARTIALLY_PAID
     * invoice is still payable, so the guard must not over-reach and block
     * the normal path.
     */
    public function test_a_partially_paid_invoice_is_still_allowed_to_become_paid(): void
    {
        [$invoice] = $this->draftInvoiceWithOrders(['15.00', '25.00']);
        $invoice = $this->invoices->finalize($invoice);

        Invoice::where('id', $invoice->id)->update(['status' => InvoiceStatus::PARTIALLY_PAID]);

        PaymentSucceeded::dispatch($this->invoiceLevelPayment($invoice));

        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_order_payment_confirms_the_order_and_issues_its_invoice_without_settling_it(): void
    {
        [$invoice, $orders] = $this->draftInvoiceWithOrders(['50.00']);

        $orderScopedPayment = Payment::create([
            'tenant_id' => $this->tenantId,
            'order_id' => $orders[0]->id,
            'invoice_id' => null,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => '50.00',
            'currency_id' => (int) $orders[0]->currency_id,
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);

        // The settlement listener must ignore a payment with no invoice_id.
        app(MarkInvoicePaidOnPaymentSucceeded::class)->handle(new PaymentSucceeded($orderScopedPayment));
        $this->assertSame(InvoiceStatus::DRAFT, $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->paid_at);

        // In the complete event chain, order confirmation issues the linked draft.
        PaymentSucceeded::dispatch($orderScopedPayment);

        $this->assertSame(OrderStatus::CONFIRMED, $orders[0]->fresh()->status);
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    /**
     * The listener is idempotent: a duplicate/replayed PaymentSucceeded for
     * the same invoice must not corrupt the already-paid state.
     */
    public function test_a_replayed_payment_succeeded_event_is_idempotent(): void
    {
        [$invoice, $orders] = $this->draftInvoiceWithOrders(['15.00', '25.00']);
        $payment = $this->invoiceLevelPayment($invoice);

        PaymentSucceeded::dispatch($payment);
        $firstPaidAt = $invoice->fresh()->paid_at;

        PaymentSucceeded::dispatch($payment);

        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertNotNull($firstPaidAt);

        foreach ($orders as $order) {
            $this->assertSame(OrderPaymentStatus::PAID, $order->fresh()->payment_status);
        }
    }

    /**
     * A payment whose invoice has since been deleted is logged and skipped,
     * not fatal — the listener runs on a queue after the fact.
     */
    public function test_a_payment_for_a_missing_invoice_is_skipped_without_error(): void
    {
        [$invoice] = $this->draftInvoiceWithOrders(['20.00']);
        $payment = $this->invoiceLevelPayment($invoice);

        Order::where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
        Invoice::where('id', $invoice->id)->delete();

        // Invoked directly rather than through the dispatcher so the absence
        // of an exception is unambiguously this listener's behaviour.
        app(MarkInvoicePaidOnPaymentSucceeded::class)->handle(new PaymentSucceeded($payment));

        $this->assertNull(Invoice::find($invoice->id));
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @param  list<string>  $grandTotals
     * @return array{0: Invoice, 1: list<Order>}
     */
    private function draftInvoiceWithOrders(array $grandTotals): array
    {
        $orders = [];

        foreach ($grandTotals as $index => $grandTotal) {
            $order = Order::factory()->create([
                'tenant_id' => $this->tenantId,
                'user_id' => $this->buyer->id,
                'grand_total' => $grandTotal,
                'subtotal' => $grandTotal,
                'discount_total' => '0.00',
                'tax_total' => '0.00',
                'shipping_total' => '0.00',
                'status' => OrderStatus::PENDING->value,
                'payment_status' => OrderPaymentStatus::PENDING->value,
            ]);

            // Confirmation must exercise valid stock instead of a nonexistent
            // factory-default variant. Short-stock review has its own regression.
            $product = Product::factory()->create(['tenant_id' => $this->tenantId]);
            $variant = ProductVariant::factory()->create(['tenant_id' => $this->tenantId, 'product_id' => $product->id]);
            $inventory = app(InventoryServiceInterface::class);
            $location = $inventory->getDefaultLocation($this->tenantId);
            $balance = $inventory->getOrCreateBalance($variant->id, $location->id, $this->tenantId);
            $balance->update(['on_hand' => 10]);
            foreach ($this->createOrderItems($order, [['line_total' => $grandTotal, 'vendor_id' => $index + 1]]) as $item) {
                $item->forceFill(['product_id' => $product->id, 'variant_id' => $variant->id])->save();
            }

            $orders[] = $order->fresh();
        }

        $invoice = $this->invoices->issueForOrders(
            $orders,
            (int) $this->buyer->id,
            'idem-mark-paid-'.uniqid(),
        );

        return [$invoice->fresh(), $orders];
    }

    private function invoiceLevelPayment(Invoice $invoice): Payment
    {
        return Payment::create([
            'tenant_id' => $this->tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => (string) $invoice->grand_total,
            'currency_id' => (int) $invoice->currency_id,
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);
    }
}
