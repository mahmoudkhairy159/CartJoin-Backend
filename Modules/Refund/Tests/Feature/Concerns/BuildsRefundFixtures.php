<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature\Concerns;

use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

trait BuildsRefundFixtures
{
    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUpRefundFixtures(): void
    {
        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
    }

    protected function createOrder(string $grandTotal, ?int $userId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId ?? User::factory()->create()->id,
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
