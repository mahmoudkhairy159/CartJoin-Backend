<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\User\Invoice;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;

class BaseInvoiceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'checkout_id' => $this->checkout_session_id,
            'invoice_number' => $this->invoice_number,
            'series' => $this->series,
            'invoiceable_type' => $this->invoiceable_type,
            'invoiceable_id' => $this->invoiceable_id,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'grand_total' => (string) $this->grand_total,
            // BE-2 item 2: stored ledger amounts (decimal strings, 2dp).
            'amount_paid' => (string) $this->amount_paid,
            'amount_credited' => (string) $this->amount_credited,
            'amount_due' => (string) $this->amount_due,
            'tax_rate' => (string) $this->tax_rate,
            'status' => $this->status?->value,
            'document_status' => $this->resource->documentStatus()?->value,
            'status_label' => $this->status?->label(),
            // Null while the invoice is a numberless DRAFT ("Pending payment").
            'issued_at' => $this->issued_at,
            'due_at' => $this->due_at,
            'paid_at' => $this->paid_at,
            // BE-2 item 5: the persisted cancellation record.
            'cancel_reason' => $this->cancel_reason,
            'cancelled_at' => $this->cancelled_at,
            'pdf_ready' => ! empty($this->pdf_path),
            'created_at' => $this->created_at,
            'orders' => $this->whenLoaded('orders', fn () => $this->orders->map(static fn ($order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'can_cancel' => $order->getAttribute('can_cancel')
                    ?? app(OrderServiceInterface::class)->mayCancel($order, Auth::guard('user-api')->user()),
                'status' => $order->status?->value,
                'status_label' => $order->status?->label(),
                'shipping_status' => $order->shipping_status?->value,
                'subtotal' => (string) $order->subtotal,
                'tax_total' => (string) $order->tax_total,
                'shipping_total' => (string) $order->shipping_total,
                'shipping_charges' => $order->shippingCharges(),
                'grand_total' => (string) $order->grand_total,
                ...($order->relationLoaded('addresses') ? [
                    'shipping_address' => app(EffectiveShippingAddressInterface::class)
                        ->forOrder((int) $order->tenant_id, (int) $order->id),
                ] : []),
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
        ];
    }
}
