<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\OrderItemRepositoryInterface;
use Modules\Order\App\Contracts\OrderReplacementInterface;
use Modules\Order\App\Contracts\OrderReplacementRepositoryInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Exceptions\ReplacementUnavailable;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Contracts\SellableVariantReadInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class OrderReplacementService implements OrderReplacementInterface
{
    public function __construct(
        private TenantContextInterface $context,
        private OrderRepositoryInterface $orders,
        private OrderItemRepositoryInterface $items,
        private OrderReplacementRepositoryInterface $replacements,
        private SellableVariantReadInterface $catalog,
        private InventoryServiceInterface $inventory,
        private InventoryLocationServiceInterface $locations,
        private EffectiveShippingAddressInterface $effectiveAddress,
    ) {}

    public function place(int $tenantId, int $originalOrderId, int $returnId, array $quantities, TenantAdmin $actor): Order
    {
        if ($tenantId !== $this->context->id() || $tenantId !== (int) $actor->tenant_id) {
            throw new ModelNotFoundException;
        }
        if (DB::transactionLevel() < 1 || $returnId < 1 || $quantities === []) {
            throw new \LogicException('Replacement placement requires a locked, inspected return.');
        }

        $original = $this->orders->lockedForMutation($tenantId, $originalOrderId);
        if ($original->isReplacement() || $original->user_id === null || $original->settlement_review_at !== null
            || in_array($original->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED, OrderStatus::REFUND_REQUESTED], true)
            || ! in_array($original->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true)) {
            throw new ReplacementUnavailable;
        }
        $items = $this->items->lockForReplacement($original, array_keys($quantities));
        $shipping = $this->effectiveAddress->forOrder($tenantId, $originalOrderId);
        if ($items->count() !== count($quantities) || $shipping === null) {
            throw new ReplacementUnavailable;
        }

        $vendorId = $original->vendor_id === null ? null : (int) $original->vendor_id;
        $variants = $items->pluck('variant_id')->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $sellers = $this->catalog->sellableVendors($tenantId, $variants, false);
        foreach ($items as $item) {
            $quantity = $quantities[(int) $item->id];
            $variantId = (int) $item->variant_id;
            if ($quantity < 1 || $quantity > (int) $item->quantity - (int) $item->refunded_qty
                || ($item->vendor_id === null ? null : (int) $item->vendor_id) !== $vendorId
                || ! array_key_exists($variantId, $sellers) || $sellers[$variantId] !== $vendorId) {
                throw new ReplacementUnavailable;
            }
        }

        $location = $this->locations->forOrder($tenantId, $vendorId) ?? throw new ReplacementUnavailable;
        $replacement = $this->replacements->createReplacement([
            'tenant_id' => $tenantId,
            'tenant_branch_id' => $location->tenant_branch_id,
            'fulfillment_location_id' => $location->id,
            'order_number' => 'RPL-'.$returnId,
            'user_id' => $original->user_id,
            'vendor_id' => $vendorId,
            'currency_id' => $original->currency_id,
            'replacement_for_return_id' => $returnId,
            'status' => OrderStatus::CONFIRMED,
            'payment_status' => PaymentStatus::PAID,
            'shipping_status' => ShippingStatus::PENDING,
            'subtotal' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00', 'grand_total' => '0.00',
            'payable_total' => '0.00', 'external_payment_due' => '0.00',
            'shipping_selection' => $original->shipping_selection,
            'placed_at' => now(),
            'settlement_completed_at' => now(),
        ]);

        foreach ($items as $item) {
            $quantity = $quantities[(int) $item->id];
            $this->replacements->recordLine($replacement, [
                'vendor_id' => $vendorId, 'product_id' => $item->product_id,
                'variant_id' => $item->variant_id, 'product_name' => $item->product_name, 'variant_name' => $item->variant_name,
                'sku' => $item->sku, 'image_url' => $item->image_url, 'quantity' => $quantity, 'unit_price' => '0.00',
                'unit_discount' => '0.00', 'tax_amount' => '0.00', 'line_total' => '0.00',
            ]);
            $reservation = $this->inventory->reserve((int) $item->variant_id, $quantity, $replacement, $tenantId);
            $this->inventory->confirmReservation($reservation);
        }
        $this->replacements->copyAddresses($original, $replacement, $shipping);
        $this->orders->recordTransition($replacement, [
            'from_status' => null, 'to_status' => OrderStatus::CONFIRMED->value,
            'comment' => null, 'changed_by_id' => $actor->getKey(), 'changed_by_type' => $actor->getMorphClass(),
            'created_at' => now(),
        ]);

        return $replacement;
    }
}
