<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature\Concerns;

use App\Enums\Tenancy\Surface;
use App\Enums\Tenancy\Origin;
use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;

trait BuildsReturnFixtures
{
    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUpReturnFixtures(): void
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

    /**
     * A paid, delivered order.
     *
     * Delivery is expressed through `status = DELIVERED` and a back-dated
     * `updated_at`, which ReturnPolicyService::resolveDeliveredAt() picks up
     * via its third branch (no shipment, no status-history row). That keeps
     * these fixtures independent of Shipping's schema while still exercising
     * the real resolution path.
     */
    protected function createDeliveredOrder(string $grandTotal = '100.00', ?int $userId = null, int $deliveredDaysAgo = 1): Order
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId ?? User::factory()->create(['tenant_id' => $this->tenantId])->id,
            'currency_id' => 1,
            'grand_total' => $grandTotal,
            'status' => OrderStatus::DELIVERED->value,
            'payment_status' => OrderPaymentStatus::PAID->value,
        ]);

        // updated_at is what resolveDeliveredAt() reads, and Eloquent would
        // otherwise stamp it to now() — set it without touching timestamps.
        $order->forceFill(['updated_at' => now()->subDays($deliveredDaysAgo)])->saveQuietly();

        return $order->fresh();
    }

    /**
     * An undelivered order — used to assert the `order_not_delivered` verdict.
     */
    protected function createUndeliveredOrder(string $grandTotal = '100.00', ?int $userId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'user_id' => $userId ?? User::factory()->create(['tenant_id' => $this->tenantId])->id,
            'currency_id' => 1,
            'grand_total' => $grandTotal,
            'status' => OrderStatus::PROCESSING->value,
            'payment_status' => OrderPaymentStatus::PAID->value,
        ]);
    }

    /**
     * A product + variant pair, optionally owned by a vendor.
     *
     * @return array{0: Product, 1: ProductVariant}
     */
    protected function createProductWithVariant(?int $vendorId = null, bool $isReturnable = true): array
    {
        $product = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'vendor_id' => $vendorId,
            'is_returnable' => $isReturnable,
        ]);

        $variant = ProductVariant::factory()->create([
            'tenant_id' => $this->tenantId,
            'product_id' => $product->id,
        ]);

        return [$product, $variant];
    }

    protected function createVendor(): Vendor
    {
        return Vendor::factory()->create();
    }

    /**
     * @param  list<array{line_total:string, tax_amount?:string, quantity?:int, product_id?:int, variant_id?:int}>  $lines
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
                'variant_id' => $line['variant_id'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'tax_amount' => $line['tax_amount'] ?? '0.00',
                'line_total' => $line['line_total'],
                'refunded_amount' => '0.00',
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
     * @param  list<OrderItem>  $items
     * @return list<array{order_item_id:int, quantity:int}>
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
        return TenantAdmin::factory()->create(['tenant_id' => $this->tenantId]);
    }
}
