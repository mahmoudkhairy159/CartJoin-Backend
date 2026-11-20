<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Models\Order;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout + BE-2 item 1: `issueForOrders()` creates ONE
 * umbrella invoice for N vendor-split orders produced by a single checkout
 * (N=1 for a single-vendor cart — the same code path, not a special case).
 * Never recomputes a total — every money value on the invoice is the
 * verbatim `bcadd` sum of the passed orders' own already-frozen totals
 * (REQ-079-005).
 *
 * BE-2 lifecycle: the invoice is created as a **numberless DRAFT** — no
 * legal number, no `issued_at`, snapshots deferred. `finalize()` is what
 * assigns the number, stamps the identity and moves it to ISSUED.
 */
class InvoiceIssuanceTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
    }

    public function test_issuing_an_invoice_transcribes_the_orders_frozen_totals_exactly(): void
    {
        $order = $this->createPaidOrder('150.00');
        $this->createOrderItems($order, [
            ['line_total' => '150.00', 'tax_amount' => '10.00'],
        ]);

        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-issuance-001');

        $this->assertSame($order->tenant_id, $invoice->tenant_id);
        $this->assertSame((string) $order->subtotal, (string) $invoice->subtotal);
        $this->assertSame((string) $order->discount_total, (string) $invoice->discount_total);
        $this->assertSame((string) $order->tax_total, (string) $invoice->tax_total);
        $this->assertSame((string) $order->shipping_total, (string) $invoice->shipping_total);
        $this->assertSame((string) $order->grand_total, (string) $invoice->grand_total);

        // BE-2 item 1: a numberless DRAFT — no payment has happened yet, so
        // no legal number, no issued_at, no snapshots.
        $this->assertSame(InvoiceStatus::DRAFT, $invoice->status);
        $this->assertNull($invoice->invoice_number);
        $this->assertNull($invoice->issued_at);
        $this->assertNull($invoice->billing_snapshot);
        $this->assertNull($invoice->issuer_snapshot);
        $this->assertSame('150.00', (string) $invoice->amount_due);
        $this->assertSame('0.00', (string) $invoice->amount_paid);

        // The order is linked back to its parent invoice.
        $this->assertSame($invoice->id, $order->fresh()->invoice_id);
    }

    public function test_finalize_assigns_the_number_identity_and_issues_the_invoice(): void
    {
        $order = $this->createPaidOrder('80.00');
        $this->createOrderItems($order, [['line_total' => '80.00']]);

        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-issuance-002');
        $finalized = $this->invoices->finalize($invoice);

        $this->assertSame(InvoiceStatus::ISSUED, $finalized->status);
        $this->assertMatchesRegularExpression('/^INV-[0-9]{6}-[0-9]{6,}$/', (string) $finalized->invoice_number);
        $this->assertNotNull($finalized->issued_at);
        $this->assertNotNull($finalized->sequence_ordinal);
        $this->assertNotEmpty($finalized->billing_snapshot);
        $this->assertNotEmpty($finalized->issuer_snapshot);
    }

    public function test_finalize_is_idempotent_and_returns_the_same_number(): void
    {
        $order = $this->createPaidOrder('80.00');
        $this->createOrderItems($order, [['line_total' => '80.00']]);

        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-issuance-002b');
        $first = $this->invoices->finalize($invoice);
        $second = $this->invoices->finalize($first);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->invoice_number, $second->invoice_number);
    }

    /**
     * Idempotency is scoped per (tenant, user, key) — matching checkout's
     * own per-user contract. A different buyer reusing another buyer's key
     * must get their own invoice, never the first buyer's.
     */
    public function test_same_idempotency_key_for_a_different_user_issues_a_distinct_invoice(): void
    {
        $orderA = $this->createPaidOrder('80.00');
        $this->createOrderItems($orderA, [['line_total' => '80.00']]);
        $orderB = $this->createPaidOrder('35.00'); // a different, freshly-created user
        $this->createOrderItems($orderB, [['line_total' => '35.00']]);
        $this->assertNotSame((int) $orderA->user_id, (int) $orderB->user_id);

        $first = $this->invoices->finalize($this->invoices->issueForOrders([$orderA->fresh()], (int) $orderA->user_id, 'idem-issuance-shared'));
        $second = $this->invoices->finalize($this->invoices->issueForOrders([$orderB->fresh()], (int) $orderB->user_id, 'idem-issuance-shared'));

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame((int) $orderA->user_id, (int) $first->user_id);
        $this->assertSame((int) $orderB->user_id, (int) $second->user_id);
        $this->assertSame('80.00', (string) $first->grand_total);
        $this->assertSame('35.00', (string) $second->grand_total);
        $this->assertSame($second->id, $orderB->fresh()->invoice_id);
    }

    public function test_invoice_items_transcribe_order_item_lines(): void
    {
        $order = $this->createPaidOrder('60.00');
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'quantity' => 2],
        ]);

        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-issuance-003')
            ->fresh(['items']);

        $this->assertCount(1, $invoice->items);
        $this->assertSame(2, $invoice->items->first()->quantity);
        $this->assertSame('60.00', (string) $invoice->items->first()->line_total);
    }

    /**
     * BE-2 item 1: numbers are consumed at FINALISATION, not at issue. Two
     * finalised checkouts in the same tenant/period get consecutive,
     * distinct numbers — never colliding, never reused.
     */
    public function test_each_finalised_checkout_gets_a_distinct_gapless_number(): void
    {
        $orderA = $this->createPaidOrder('10.00');
        $this->createOrderItems($orderA, [['line_total' => '10.00']]);
        $orderB = $this->createPaidOrder('20.00');
        $this->createOrderItems($orderB, [['line_total' => '20.00']]);

        $invoiceA = $this->invoices->finalize(
            $this->invoices->issueForOrders([$orderA->fresh()], (int) $orderA->user_id, 'idem-issuance-004a'),
        );
        $invoiceB = $this->invoices->finalize(
            $this->invoices->issueForOrders([$orderB->fresh()], (int) $orderB->user_id, 'idem-issuance-004b'),
        );

        $this->assertNotSame($invoiceA->invoice_number, $invoiceB->invoice_number);
        $this->assertSame(2, (int) $invoiceB->sequence_ordinal);
        $this->assertNotNull(Order::find($orderA->id));
    }

    /**
     * 079-multi-vendor-checkout: multiple orders passed together are all
     * transcribed under ONE invoice, with totals summed exactly
     * (REQ-079-005).
     */
    public function test_multiple_orders_issue_under_one_invoice_with_summed_totals(): void
    {
        $orderA = $this->createPaidOrder('30.00');
        $this->createOrderItems($orderA, [['line_total' => '30.00']]);
        $orderB = $this->createPaidOrder('45.00', (int) $orderA->user_id);
        $this->createOrderItems($orderB, [['line_total' => '45.00']]);

        $invoice = $this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-issuance-multi',
        )->fresh(['items', 'orders']);

        $this->assertCount(2, $invoice->orders);
        $this->assertSame('75.00', (string) $invoice->subtotal);
        $this->assertSame('75.00', (string) $invoice->grand_total);
        $this->assertSame($invoice->id, $orderA->fresh()->invoice_id);
        $this->assertSame($invoice->id, $orderB->fresh()->invoice_id);
    }
}
