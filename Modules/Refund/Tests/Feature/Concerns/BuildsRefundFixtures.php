<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature\Concerns;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use PHPUnit\Framework\MockObject\MockObject;

trait BuildsRefundFixtures
{
    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUpRefundFixtures(): void
    {
        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;

        // These suites drive the services directly, with no request to run
        // InitializeCurrentTenant. BaseRepository::updateOne() fails closed
        // on a missing context (`whereRaw('1 = 0')`), so every write through
        // it found nothing and reported failure.
        app(TenantContextInterface::class)->initialize(
            $this->tenant,
            Surface::TENANT_ADMIN,
            Origin::UNIT_OF_WORK,
        );
    }

    protected function mockPaymobGateway(): PaymentGatewayInterface&MockObject
    {
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->method('capabilities')->willReturn(new GatewayCapabilities(GatewayKind::ONLINE, true, true, false));
        $this->app->instance('payment-gateway.paymob', $driver);

        return $driver;
    }

    protected function createOrder(string $grandTotal, ?int $userId = null, ?int $vendorId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId ?? User::factory()->create()->id,
            'vendor_id' => $vendorId,
            'currency_id' => 1,
            'grand_total' => $grandTotal,
            'payment_status' => OrderPaymentStatus::PAID->value,
        ]);
    }

    /**
     * @param  list<array{line_total:string, tax_amount?:string, quantity?:int, product_id?:int, vendor_id?:int, refunded_amount?:string}>  $lines
     * @return list<OrderItem>
     */
    protected function createOrderItems(Order $order, array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $items[] = OrderItem::factory()->create([
                'order_id' => $order->id,
                'tenant_id' => $this->tenantId,
                'product_id' => $line['product_id'] ?? 1,
                'vendor_id' => $line['vendor_id'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'tax_amount' => $line['tax_amount'] ?? '0.00',
                'line_total' => $line['line_total'],
                'refunded_amount' => $line['refunded_amount'] ?? '0.00',
                'refunded_qty' => 0,
            ]);
        }

        return $items;
    }

    protected function createPaidPayment(
        Order $order,
        string $amount,
        PaymentGatewayProvider $provider = PaymentGatewayProvider::COD,
    ): Payment {
        return Payment::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'provider' => $provider,
            'amount' => $amount,
            'currency_id' => $order->currency_id,
            'status' => PaymentStatus::PAID,
            'provider_transaction_id' => 'txn-'.$order->id.'-'.uniqid(),
            'paid_at' => now(),
            'refunded_amount' => '0.00',
        ]);
    }

    /**
     * 079-multi-vendor-checkout shape: one umbrella Invoice covering N
     * sibling orders, funded by ONE payment stored with
     * payments.invoice_id = invoice.id and payments.order_id = NULL.
     *
     * Creates the Invoice row (no Invoice factory exists — mirrors the
     * inline pattern in Modules/Payment/Tests/Feature/PaymentServiceTest),
     * links every given order via orders.invoice_id, then creates the
     * shared PAID payment. The invoice's grand_total is the sum of its
     * orders' grand_totals; $amount is the payment's own amount so a test
     * can deliberately over/under-fund the invoice.
     *
     * @param  list<Order>  $orders
     */
    protected function createPaidInvoicePayment(
        array $orders,
        string $amount,
        PaymentGatewayProvider $provider = PaymentGatewayProvider::COD,
    ): Payment {
        $first = $orders[0];

        $invoiceTotal = '0.00';

        foreach ($orders as $order) {
            $invoiceTotal = bcadd($invoiceTotal, (string) $order->grand_total, 2);
        }

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-TEST-'.$first->id.'-'.uniqid(),
            'series' => 'standard',
            'user_id' => $first->user_id,
            'idempotency_key' => 'idem-test-'.$first->id.'-'.uniqid(),
            'currency_id' => $first->currency_id,
            'subtotal' => $invoiceTotal,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $invoiceTotal,
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::PAID,
            'issued_at' => now(),
            'paid_at' => now(),
        ]);

        foreach ($orders as $order) {
            $order->forceFill(['invoice_id' => $invoice->id])->save();
        }

        return Payment::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'provider' => $provider,
            'amount' => $amount,
            'currency_id' => $first->currency_id,
            'status' => PaymentStatus::PAID,
            'provider_transaction_id' => 'txn-inv-'.$invoice->id.'-'.uniqid(),
            'paid_at' => now(),
            'refunded_amount' => '0.00',
        ]);
    }

    /**
     * @return list<array{order_item_id:int, quantity?:int}>
     */
    protected function linePayload(array $items): array
    {
        return array_map(static fn (OrderItem $item): array => [
            'order_item_id' => (int) $item->id,
            'quantity' => (int) $item->quantity,
        ], $items);
    }

    protected function makeTenantAdmin(): TenantAdmin
    {
        return TenantAdmin::factory()->create([
            'tenant_id' => $this->tenantId,
        ]);
    }
}
