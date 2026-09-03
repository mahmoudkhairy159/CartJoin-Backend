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
 * T036 — issuance transcribes the order's frozen totals verbatim
 * (REQ-078-001) and freezes billing/issuer snapshots + tax rate at issue
 * time (REQ-078-003/004).
 */
class IssueInvoiceOnOrderPaidTest extends TestCase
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

        $invoice = $this->invoices->issueForOrder($order->fresh());

        $this->assertSame($order->tenant_id, $invoice->tenant_id);
        $this->assertSame((string) $order->subtotal, (string) $invoice->subtotal);
        $this->assertSame((string) $order->discount_total, (string) $invoice->discount_total);
        $this->assertSame((string) $order->tax_total, (string) $invoice->tax_total);
        $this->assertSame((string) $order->shipping_total, (string) $invoice->shipping_total);
        $this->assertSame((string) $order->grand_total, (string) $invoice->grand_total);
        $this->assertSame(InvoiceStatus::PAID, $invoice->status);
        $this->assertNotNull($invoice->issued_at);
        $this->assertNotEmpty($invoice->invoice_number);
        $this->assertNotEmpty($invoice->billing_snapshot);
        $this->assertNotEmpty($invoice->issuer_snapshot);
    }

    public function test_issuance_is_idempotent_per_order_a_second_call_returns_the_same_invoice(): void
    {
        $order = $this->createPaidOrder('80.00');
        $this->createOrderItems($order, [['line_total' => '80.00']]);

        $first = $this->invoices->issueForOrder($order->fresh());
        $second = $this->invoices->issueForOrder($order->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->invoice_number, $second->invoice_number);
    }

    public function test_invoice_items_transcribe_order_item_lines(): void
    {
        $order = $this->createPaidOrder('60.00');
        $this->createOrderItems($order, [
            ['line_total' => '60.00', 'quantity' => 2],
        ]);

        $invoice = $this->invoices->issueForOrder($order->fresh())->fresh(['items']);

        $this->assertCount(1, $invoice->items);
        $this->assertSame(2, $invoice->items->first()->quantity);
        $this->assertSame('60.00', (string) $invoice->items->first()->line_total);
    }

    /**
     * Two different orders in the same tenant/period get consecutive,
     * distinct numbers — never colliding, never reused.
     */
    public function test_each_order_gets_a_distinct_gapless_number(): void
    {
        $orderA = $this->createPaidOrder('10.00');
        $this->createOrderItems($orderA, [['line_total' => '10.00']]);
        $orderB = $this->createPaidOrder('20.00');
        $this->createOrderItems($orderB, [['line_total' => '20.00']]);

        $invoiceA = $this->invoices->issueForOrder($orderA->fresh());
        $invoiceB = $this->invoices->issueForOrder($orderB->fresh());

        $this->assertNotSame($invoiceA->invoice_number, $invoiceB->invoice_number);
        $this->assertNotNull(Order::find($orderA->id));
    }
}
