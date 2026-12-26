<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Models\Cart;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Invoice\App\Contracts\CheckoutOrderRepositoryInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Repositories\Concerns\ChecksDocumentWrites;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Vendor\App\Services\VendorFulfillment;

final class CheckoutOrderRepository implements CheckoutOrderRepositoryInterface
{
    use ChecksDocumentWrites;

    /** The basket has already been scoped and validated, including transient order-draft lines. */
    public function placementLines(Cart $cart): Collection
    {
        return $cart->items->loadMissing([
            'variant.translations',
            'variant.image' => fn ($image) => $image->whereHas('product', fn ($product) => $product->where('tenant_id', $cart->tenant_id)),
            'variant.product.translations',
            'variant.product.categories' => fn ($categories) => $categories->where('categories.tenant_id', $cart->tenant_id),
        ]);
    }

    public function lockActiveVendors(array $vendorIds): Collection
    {
        return DB::table('vendors')->whereIn('id', $vendorIds)->where('is_active', 1)->orderBy('id')
            ->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id);
    }

    public function vendorLocation(int $tenantId, int $vendorId, VendorFulfillment $fulfillment): ?InventoryLocation
    {
        $locations = InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
            ->availableForCheckout()->inCheckoutOrder()->select('inventory_locations.*');

        return $fulfillment->scopeLocations($locations, $vendorId)->first();
    }

    public function orderCount(int $tenantId, DateTimeInterface $start, DateTimeInterface $end): int
    {
        return Order::query()->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count();
    }

    public function placeOrder(int $tenantId, int $buyerId, array $attributes): Order
    {
        return $this->persistDocument(new Order(['tenant_id' => $tenantId, 'user_id' => $buyerId] + $attributes));
    }

    public function recordLine(Order $order, array $attributes): OrderItem
    {
        return $this->persistDocument(new OrderItem(['order_id' => $order->id, 'tenant_id' => $order->tenant_id] + $attributes));
    }

    public function recordAddress(Order $order, array $attributes): OrderAddress
    {
        return $this->persistDocument(new OrderAddress(['order_id' => $order->id, 'tenant_id' => $order->tenant_id] + $attributes));
    }

    public function applyGiftCards(Order $order, string $amount, string $remaining): void
    {
        $this->persistDocument($order->forceFill(['gift_card_total' => $amount, 'external_payment_due' => $remaining]));
    }

    public function applyWallet(Order $order, string $amount, string $remaining): void
    {
        $this->persistDocument($order->forceFill(['wallet_total' => $amount, 'external_payment_due' => $remaining]));
    }

    public function latestPayment(Invoice $invoice): ?Payment
    {
        return Payment::query()->where('tenant_id', $invoice->tenant_id)
            ->where('invoice_id', $invoice->id)->where('currency_id', $invoice->currency_id)
            ->where('status', '!=', PaymentStatusCode::FAILED->value)
            ->orderByDesc('id')->first();
    }
}
