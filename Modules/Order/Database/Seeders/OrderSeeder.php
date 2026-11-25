<?php

declare(strict_types=1);

namespace Modules\Order\Database\Seeders;

use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Coupon\App\Models\Coupon;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\User\App\Models\User;

/**
 * Seeds deterministic order snapshots covering every order/payment/shipping state.
 *
 * Idempotent by (tenant_id, order_number). Requires the root DatabaseSeeder to
 * run Tenant, User, Product, Currency, and Coupon seeders first.
 */
class OrderSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);
        $fallbackCurrencyId = Currency::query()->value('id');

        if ($tenants->isEmpty() || $fallbackCurrencyId === null) {
            $this->command?->warn('OrderSeeder: tenants and currencies are required.');

            return;
        }

        $created = 0;
        $updated = 0;
        $skippedTenants = 0;
        $itemsSeeded = 0;
        $now = $this->seedNow();

        foreach ($tenants as $tenant) {
            $users = User::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->get(['id', 'name', 'phone']);
            $products = $this->tenantProducts((int) $tenant->id);
            $productGroups = $products
                ->groupBy(fn (array $product): string => $product['vendor_id'] === null
                    ? 'platform'
                    : 'vendor-'.$product['vendor_id'])
                ->values();
            $currencyId = TenantSetting::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->value('currency_id') ?? $fallbackCurrencyId;

            if ($users->isEmpty() || $products->isEmpty()) {
                $this->command?->warn(
                    "OrderSeeder: tenant {$tenant->id} has no seeded users or priced products; skipping."
                );
                $skippedTenants++;

                continue;
            }

            $coupon = Coupon::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->first(['id', 'code']);

            foreach ($this->orderDefinitions() as $index => $definition) {
                $orderNumber = sprintf('SEED-%03d-%03d', $tenant->id, $index + 1);
                $order = Order::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('order_number', $orderNumber)
                    ->first();
                $existed = $order !== null;

                // An issued invoice owns an immutable transcription of these
                // lines. Preserve the checkout snapshot on repeated seeding.
                if ($order?->invoice_id !== null) {
                    $updated++;

                    continue;
                }

                $order ??= new Order;

                $placedAt = $now->copy()->subDays($definition['days_ago']);
                $user = $users[$index % $users->count()];
                // Checkout creates one order per vendor. Keep every seeded
                // order single-vendor even when the catalog mixes platform
                // and marketplace products.
                $vendorProducts = $productGroups[$index % $productGroups->count()];
                $selectedProducts = collect([
                    $vendorProducts[$index % $vendorProducts->count()],
                    $vendorProducts[($index + 1) % $vendorProducts->count()],
                ])->unique('product_id')->values();
                // Every selected product comes from one vendor group, so the
                // order-level owner is simply that group's vendor (NULL for
                // platform/tenant-owned products) — mirrors checkout.
                $orderVendorId = $selectedProducts->first()['vendor_id'];
                $financials = $this->financials($selectedProducts, $index, $coupon !== null);
                $paidAt = in_array($definition['payment_status'], [
                    PaymentStatus::PAID,
                    PaymentStatus::REFUNDED,
                    PaymentStatus::PARTIAL_REFUND,
                ], true) ? ($definition['days_ago'] === 0 ? $placedAt->copy() : $placedAt->copy()->addHours(2)) : null;
                $refundedTotal = match ($definition['payment_status']) {
                    PaymentStatus::REFUNDED => $financials['grand_total'],
                    PaymentStatus::PARTIAL_REFUND => $this->minimum('25.00', $financials['grand_total']),
                    default => '0.00',
                };

                DB::transaction(function () use (
                    $order,
                    $tenant,
                    $user,
                    $orderNumber,
                    $definition,
                    $currencyId,
                    $coupon,
                    $financials,
                    $paidAt,
                    $refundedTotal,
                    $placedAt,
                    $selectedProducts,
                    $orderVendorId,
                    $index,
                    &$itemsSeeded,
                ): void {
                    $order->timestamps = false;
                    $order->forceFill([
                        'tenant_id' => $tenant->id,
                        'user_id' => $user->id,
                        'vendor_id' => $orderVendorId,
                        'order_number' => $orderNumber,
                        'status' => $definition['status'],
                        'currency_id' => $currencyId,
                        'subtotal' => $financials['subtotal'],
                        'discount_total' => $financials['discount_total'],
                        'coupon_id' => $financials['uses_coupon'] ? $coupon?->id : null,
                        'coupon_code' => $financials['uses_coupon'] ? $coupon?->code : null,
                        'coupon_discount' => $financials['coupon_discount'],
                        'tax_total' => $financials['tax_total'],
                        'shipping_total' => $financials['shipping_total'],
                        'grand_total' => $financials['grand_total'],
                        'refunded_total' => $refundedTotal,
                        'payable_total' => $financials['grand_total'],
                        'gift_card_total' => $financials['gift_card_total'],
                        'wallet_total' => $financials['wallet_total'],
                        'external_payment_due' => $financials['external_payment_due'],
                        'payment_status' => $definition['payment_status'],
                        'shipping_status' => $definition['shipping_status'],
                        'paid_at' => $paidAt,
                        'notes' => $definition['note'],
                        'idempotency_key' => "seed-order-{$tenant->id}-".($definition['key']),
                        'placed_at' => $placedAt,
                        'created_at' => $placedAt,
                        'updated_at' => $placedAt,
                    ])->saveQuietly();
                    $order->timestamps = true;

                    OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->delete();
                    OrderAddress::withoutGlobalScopes()->where('order_id', $order->id)->delete();
                    OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->delete();
                    OrderNote::withoutGlobalScopes()->where('order_id', $order->id)->delete();

                    foreach ($selectedProducts as $lineIndex => $product) {
                        $this->createItem($order, $product, $lineIndex, $index, $placedAt);
                        $itemsSeeded++;
                    }

                    $this->createAddresses($order, $user, $placedAt);
                    $this->createHistory($order, $definition['status'], $placedAt);
                    $this->createNoteThread($order, $definition['note'], $placedAt, [
                        ['body' => 'Customer notified by email with the order summary and tracking timeline.', 'internal' => false],
                        ['body' => 'Inventory reserved for all line items; no stock shortfalls.', 'internal' => true],
                        ['body' => 'Fraud screening passed — address and payment details matched.', 'internal' => true],
                    ]);
                });

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('OrderSeeder', [
            'Tenants seeded' => $tenants->count() - $skippedTenants,
            'Tenants skipped' => $skippedTenants,
            'Orders created' => $created,
            'Orders updated' => $updated,
            'Items seeded' => $itemsSeeded,
            'Orders in database' => Order::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return Collection<int, array{product_id: int, variant_id: int, vendor_id: ?int, product_name: string, variant_name: ?string, sku: ?string, price: string}>
     */
    private function tenantProducts(int $tenantId): Collection
    {
        return Product::withoutGlobalScopes()
            ->with(['translations', 'variants' => fn ($variants) => $variants->withoutGlobalScopes()
                ->where('price', '>', 0)->orderBy('id')->limit(1)->with('translations')])
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->limit(6)
            ->get()
            ->map(function (Product $product): ?array {
                $variant = $product->variants->first();

                if ($variant === null) {
                    return null;
                }

                return [
                    'product_id' => (int) $product->id,
                    'variant_id' => (int) $variant->id,
                    'vendor_id' => $product->vendor_id === null ? null : (int) $product->vendor_id,
                    'product_name' => $product->translate('en')?->name ?? "Product #{$product->id}",
                    'variant_name' => $variant->translate('en')?->name,
                    'sku' => $variant->sku,
                    'price' => (string) $variant->price,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  Collection<int, array{product_id: int, variant_id: int, vendor_id: ?int, product_name: string, variant_name: ?string, sku: ?string, price: string}>  $products
     * @return array{subtotal: string, discount_total: string, coupon_discount: string, tax_total: string, shipping_total: string, grand_total: string, gift_card_total: string, wallet_total: string, external_payment_due: string, uses_coupon: bool}
     */
    private function financials(Collection $products, int $index, bool $couponAvailable): array
    {
        $subtotal = '0.00';
        $itemDiscount = '0.00';
        $taxTotal = '0.00';

        foreach ($products as $lineIndex => $product) {
            $quantity = (string) (($index + $lineIndex) % 2 + 1);
            $unitDiscount = ($index + $lineIndex) % 3 === 0 ? '5.00' : '0.00';
            $lineSubtotal = bcmul($product['price'], $quantity, 2);
            $lineDiscount = bcmul($unitDiscount, $quantity, 2);
            $lineTax = bcmul($this->nonNegative(bcsub($lineSubtotal, $lineDiscount, 2)), '0.14', 2);

            $subtotal = bcadd($subtotal, $lineSubtotal, 2);
            $itemDiscount = bcadd($itemDiscount, $lineDiscount, 2);
            $taxTotal = bcadd($taxTotal, $lineTax, 2);
        }

        $usesCoupon = $couponAvailable && $index % 4 === 0;
        $couponDiscount = $usesCoupon ? $this->minimum('10.00', $subtotal) : '0.00';
        $discountTotal = bcadd($itemDiscount, $couponDiscount, 2);
        $shippingTotal = $index % 3 === 0 ? '0.00' : '25.00';
        $grandTotal = bcadd(
            $this->nonNegative(bcsub($subtotal, $discountTotal, 2)),
            bcadd($taxTotal, $shippingTotal, 2),
            2,
        );
        $giftCardTotal = $index % 5 === 0 ? $this->minimum('10.00', $grandTotal) : '0.00';
        $remaining = $this->nonNegative(bcsub($grandTotal, $giftCardTotal, 2));
        $walletTotal = $index % 4 === 0 ? $this->minimum('15.00', $remaining) : '0.00';

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'coupon_discount' => $couponDiscount,
            'tax_total' => $taxTotal,
            'shipping_total' => $shippingTotal,
            'grand_total' => $grandTotal,
            'gift_card_total' => $giftCardTotal,
            'wallet_total' => $walletTotal,
            'external_payment_due' => $this->nonNegative(bcsub($remaining, $walletTotal, 2)),
            'uses_coupon' => $usesCoupon,
        ];
    }

    /** @param array{product_id: int, variant_id: int, vendor_id: ?int, product_name: string, variant_name: ?string, sku: ?string, price: string} $product */
    private function createItem(Order $order, array $product, int $lineIndex, int $orderIndex, CarbonInterface $createdAt): void
    {
        $quantity = ($orderIndex + $lineIndex) % 2 + 1;
        $unitDiscount = ($orderIndex + $lineIndex) % 3 === 0 ? '5.00' : '0.00';
        $lineSubtotal = bcmul($product['price'], (string) $quantity, 2);
        $lineDiscount = bcmul($unitDiscount, (string) $quantity, 2);
        $taxAmount = bcmul($this->nonNegative(bcsub($lineSubtotal, $lineDiscount, 2)), '0.14', 2);
        $lineTotal = bcadd($this->nonNegative(bcsub($lineSubtotal, $lineDiscount, 2)), $taxAmount, 2);

        $item = new OrderItem;
        $item->timestamps = false;
        $item->forceFill([
            'order_id' => $order->id,
            'tenant_id' => $order->tenant_id,
            'variant_id' => $product['variant_id'],
            'product_id' => $product['product_id'],
            // Lines always agree with the order-level owner.
            'vendor_id' => $order->vendor_id ?? $product['vendor_id'],
            'product_name' => $product['product_name'],
            'variant_name' => $product['variant_name'],
            'sku' => $product['sku'],
            'unit_price' => $product['price'],
            'unit_discount' => $unitDiscount,
            'tax_amount' => $taxAmount,
            'quantity' => $quantity,
            'line_total' => $lineTotal,
            'refunded_amount' => $order->payment_status === PaymentStatus::REFUNDED ? $lineTotal : '0.00',
            'refunded_qty' => $order->payment_status === PaymentStatus::REFUNDED ? $quantity : 0,
            'image_url' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();
    }

    private function createAddresses(Order $order, User $user, CarbonInterface $createdAt): void
    {
        $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [];
        $firstName = $parts[0] ?? 'Seed';
        $lastName = $parts[1] ?? 'Customer';

        foreach (['shipping', 'billing'] as $type) {
            $address = new OrderAddress;
            $address->timestamps = false;
            $address->forceFill([
                'order_id' => $order->id,
                'tenant_id' => $order->tenant_id,
                'type' => $type,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $user->phone,
                'address_line_1' => $type === 'shipping' ? '12 Nile Commerce Street' : '8 Market Square',
                'address_line_2' => $type === 'shipping' ? 'Apartment 4B' : null,
                'city' => 'Cairo',
                'state' => 'Cairo',
                'country' => 'Egypt',
                'postal_code' => '11511',
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->saveQuietly();
        }
    }

    private function createHistory(Order $order, OrderStatus $status, CarbonInterface $placedAt): void
    {
        $previous = null;

        foreach ($this->historyFor($status) as $step => $nextStatus) {
            $history = new OrderStatusHistory;
            $history->timestamps = false;
            $history->forceFill([
                'order_id' => $order->id,
                'tenant_id' => $order->tenant_id,
                'from_status' => $previous?->value,
                'to_status' => $nextStatus->value,
                'comment' => $step === 0 ? 'Order placed by seeded customer.' : 'Seeded lifecycle transition.',
                'changed_by_id' => null,
                'changed_by_type' => null,
                'created_at' => $placedAt->copy()->addHours($step),
            ])->saveQuietly();
            $previous = $nextStatus;
        }
    }

    private function createNote(
        Order $order,
        string $body,
        CarbonInterface $createdAt,
        bool $isInternal = true,
        ?string $authorType = null,
        ?int $authorId = null,
        int $minutesAfterPlacement = 15,
    ): void {
        $note = new OrderNote;
        $note->timestamps = false;
        $note->forceFill([
            'order_id' => $order->id,
            'tenant_id' => $order->tenant_id,
            'body' => $body,
            'is_internal' => $isInternal ? 1 : 0,
            'created_by_id' => $authorId,
            'created_by_type' => $authorType,
            'created_at' => $createdAt->copy()->addMinutes($minutesAfterPlacement),
            'updated_at' => $createdAt->copy()->addMinutes($minutesAfterPlacement),
        ])->saveQuietly();
    }

    /**
     * A believable note thread per order: an internal ops line, a
     * customer-visible update, and (when the definition supplies one) the
     * status-specific ops note — so the admin notes tab shows a real,
     * readable conversation instead of a single terse system line.
     *
     * @param list<array{body: string, internal?: bool}> $extras
     */
    private function createNoteThread(Order $order, string $statusNote, CarbonInterface $placedAt, array $extras = []): void
    {
        $this->createNote($order, $statusNote, $placedAt, isInternal: true);

        foreach ($extras as $i => $extra) {
            $this->createNote(
                $order,
                $extra['body'],
                $placedAt,
                isInternal: $extra['internal'] ?? false,
                minutesAfterPlacement: 30 + ($i * 45),
            );
        }
    }

    /** @return list<OrderStatus> */
    private function historyFor(OrderStatus $status): array
    {
        return match ($status) {
            OrderStatus::PENDING => [OrderStatus::PENDING],
            OrderStatus::CONFIRMED => [OrderStatus::PENDING, OrderStatus::CONFIRMED],
            OrderStatus::PROCESSING => [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING],
            OrderStatus::SHIPPED => [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING, OrderStatus::SHIPPED],
            OrderStatus::DELIVERED => [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING, OrderStatus::SHIPPED, OrderStatus::DELIVERED],
            OrderStatus::CANCELLED => [OrderStatus::PENDING, OrderStatus::CANCELLED],
            OrderStatus::REFUND_REQUESTED => [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING, OrderStatus::SHIPPED, OrderStatus::DELIVERED, OrderStatus::REFUND_REQUESTED],
            OrderStatus::REFUNDED => [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING, OrderStatus::SHIPPED, OrderStatus::DELIVERED, OrderStatus::REFUND_REQUESTED, OrderStatus::REFUNDED],
        };
    }

    private function minimum(string $left, string $right): string
    {
        return bccomp($left, $right, 2) <= 0 ? $left : $right;
    }

    private function nonNegative(string $value): string
    {
        return bccomp($value, '0.00', 2) < 0 ? '0.00' : $value;
    }

    /**
     * @return list<array{key: string, status: OrderStatus, payment_status: PaymentStatus, shipping_status: ShippingStatus, days_ago: int, note: string}>
     */
    private function orderDefinitions(): array
    {
        return [
            ['key' => 'pending-card', 'status' => OrderStatus::PENDING, 'payment_status' => PaymentStatus::PENDING, 'shipping_status' => ShippingStatus::PENDING, 'days_ago' => 1, 'note' => 'Awaiting online payment.'],
            ['key' => 'pending-transfer', 'status' => OrderStatus::PENDING, 'payment_status' => PaymentStatus::AWAITING_CONFIRMATION, 'shipping_status' => ShippingStatus::PENDING, 'days_ago' => 2, 'note' => 'Bank transfer confirmation is pending.'],
            ['key' => 'pending-proof', 'status' => OrderStatus::PENDING, 'payment_status' => PaymentStatus::PENDING_APPROVAL, 'shipping_status' => ShippingStatus::PENDING, 'days_ago' => 3, 'note' => 'Payment proof is awaiting review.'],
            ['key' => 'confirmed', 'status' => OrderStatus::CONFIRMED, 'payment_status' => PaymentStatus::PAID, 'shipping_status' => ShippingStatus::PENDING, 'days_ago' => 0, 'note' => 'Payment captured; order confirmed.'],
            ['key' => 'processing', 'status' => OrderStatus::PROCESSING, 'payment_status' => PaymentStatus::PAID, 'shipping_status' => ShippingStatus::PROCESSING, 'days_ago' => 6, 'note' => 'Warehouse is preparing the order.'],
            ['key' => 'shipped', 'status' => OrderStatus::SHIPPED, 'payment_status' => PaymentStatus::PAID, 'shipping_status' => ShippingStatus::SHIPPED, 'days_ago' => 9, 'note' => 'Order handed to the carrier.'],
            ['key' => 'delivered', 'status' => OrderStatus::DELIVERED, 'payment_status' => PaymentStatus::PAID, 'shipping_status' => ShippingStatus::DELIVERED, 'days_ago' => 14, 'note' => 'Delivery completed successfully.'],
            ['key' => 'cancelled', 'status' => OrderStatus::CANCELLED, 'payment_status' => PaymentStatus::FAILED, 'shipping_status' => ShippingStatus::PENDING, 'days_ago' => 12, 'note' => 'Payment failed; order cancelled.'],
            ['key' => 'refund-requested', 'status' => OrderStatus::REFUND_REQUESTED, 'payment_status' => PaymentStatus::PAID, 'shipping_status' => ShippingStatus::DELIVERED, 'days_ago' => 20, 'note' => 'Customer requested a refund after delivery.'],
            ['key' => 'refunded', 'status' => OrderStatus::REFUNDED, 'payment_status' => PaymentStatus::REFUNDED, 'shipping_status' => ShippingStatus::RETURNED, 'days_ago' => 30, 'note' => 'Order returned and fully refunded.'],
            ['key' => 'partial-refund', 'status' => OrderStatus::DELIVERED, 'payment_status' => PaymentStatus::PARTIAL_REFUND, 'shipping_status' => ShippingStatus::DELIVERED, 'days_ago' => 25, 'note' => 'One order line was partially refunded.'],
        ];
    }
}
