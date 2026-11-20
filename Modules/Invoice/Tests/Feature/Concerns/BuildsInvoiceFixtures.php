<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature\Concerns;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

trait BuildsInvoiceFixtures
{
    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUpInvoiceFixtures(): void
    {
        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
        app(TenantContextInterface::class)->initialize(
            $this->tenant,
            Surface::CUSTOMER,
            Origin::UNIT_OF_WORK,
        );
    }

    protected function createPaidOrder(string $grandTotal, ?int $userId = null, ?int $vendorId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId ?? User::factory()->create(['tenant_id' => $this->tenantId])->id,
            'vendor_id' => $vendorId,
            'currency_id' => $this->invoiceFixtureCurrencyId(),
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $grandTotal,
            'payment_status' => OrderPaymentStatus::PAID->value,
        ]);
    }

    protected function invoiceFixtureCurrencyId(): int
    {
        return (int) (Currency::query()->oldest('id')->first() ?? Currency::factory()->usd()->create())->id;
    }

    /**
     * @param  list<array{line_total:string, tax_amount?:string, quantity?:int, product_id?:int, vendor_id?:int}>  $lines
     * @return list<OrderItem>
     */
    protected function createOrderItems(Order $order, array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $items[] = OrderItem::factory()->create([
                'order_id' => $order->id,
                'tenant_id' => $this->tenantId,
                'product_id' => $line['product_id'] ?? Product::factory()->create(['tenant_id' => $this->tenantId])->id,
                'vendor_id' => $line['vendor_id'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'unit_discount' => '0.00',
                'tax_amount' => $line['tax_amount'] ?? '0.00',
                'line_total' => $line['line_total'],
                'unit_price' => $line['line_total'],
            ]);
        }

        return $items;
    }

    /**
     * Move an issued invoice to `paid`, as the invoice-level payment capture
     * would. Credit notes only transition invoices in
     * `InvoiceStatus::creditableValues()`, so refund tests must pass through
     * this step to mirror the real checkout → payment → refund sequence.
     */
    protected function markInvoicePaid(Invoice $invoice): Invoice
    {
        $invoice = app(InvoiceServiceInterface::class)->finalize($invoice);
        Invoice::where('id', $invoice->id)->update([
            'status' => InvoiceStatus::PAID,
            'paid_at' => now(),
        ]);

        return $invoice->fresh();
    }

    /**
     * @param  list<array{order_item_id:int, amount:string, tax_amount?:string, quantity?:int}>  $lines
     */
    protected function createSettledRefund(Order $order, array $lines): Refund
    {
        $refund = Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'currency_id' => $order->currency_id,
            'amount' => array_reduce($lines, static fn (string $c, array $l): string => bcadd($c, $l['amount'], 2), '0.00'),
            'status' => RefundStatus::SUCCEEDED,
            'settled_at' => now(),
        ]);

        foreach ($lines as $line) {
            RefundItem::factory()->create([
                'refund_id' => $refund->id,
                'order_item_id' => $line['order_item_id'],
                'quantity' => $line['quantity'] ?? 1,
                'amount' => $line['amount'],
                'tax_amount' => $line['tax_amount'] ?? '0.00',
            ]);
        }

        return $refund->fresh();
    }
}
