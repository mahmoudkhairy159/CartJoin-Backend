<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\User\Invoice;

use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Payment\App\Http\Resources\Api\Payment\PaymentResource;

class InvoiceResource extends BaseInvoiceResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'payment' => $this->whenLoaded('payments', fn () => ($latest = $this->payments->sortByDesc('id')->first()) ? new PaymentResource($latest) : null),
            'billing_snapshot' => $this->billing_snapshot,
            'issuer_snapshot' => $this->issuer_snapshot,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_subtotal' => (string) $item->line_subtotal,
                'discount_amount' => (string) $item->discount_amount,
                'tax_amount' => (string) $item->tax_amount,
                'line_total' => (string) $item->line_total,
                'tax_rate' => (string) $item->tax_rate,
            ])),
            // 079-multi-vendor-checkout: the per-vendor order breakdown —
            // the buyer's only way to see order-level detail, since there is
            // no direct Order endpoint on this guard (REQ-079-008). Items ride
            // along (product name, snapshot image, ids) so the buyer's invoice
            // card can render real line items with thumbnails and vendor.
            'orders' => $this->whenLoaded('orders', fn () => $this->orders->map(static fn ($order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'can_cancel' => app(OrderServiceInterface::class)->mayCancel($order, Auth::guard('user-api')->user()),
                'status' => $order->status?->value,
                'status_label' => $order->status?->label(),
                'shipping_status' => $order->shipping_status?->value,
                'subtotal' => (string) $order->subtotal,
                'tax_total' => (string) $order->tax_total,
                'shipping_total' => (string) $order->shipping_total,
                'grand_total' => (string) $order->grand_total,
                'vendor' => $order->vendor ? [
                    'id' => $order->vendor->id,
                    'name' => $order->vendor->name,
                ] : null,
                'items' => $order->items->map(static fn ($item): array => [
                    'id' => $item->id,
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'sku' => $item->sku,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'image' => $item->image_url,
                    'quantity' => $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'discount' => (string) $item->unit_discount,
                    'line_total' => (string) $item->line_total,
                ]),
            ])),
        ]);
    }
}
