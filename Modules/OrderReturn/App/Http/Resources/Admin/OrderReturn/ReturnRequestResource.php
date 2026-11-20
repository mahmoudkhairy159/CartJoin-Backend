<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Admin\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Http\Resources\ReplacementOrderResource;
use Illuminate\Support\Str;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnItemResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnReceiptResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnShipmentResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnStatusHistoryResource;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource;
use Modules\Refund\App\Http\Resources\Admin\Refund\RefundResource;

/**
 * Platform Admin's cross-tenant, read-only view.
 *
 * The base shape matches the Tenant resource — the difference between the two
 * surfaces is scope (unscoped vs tenant-filtered) and write access (none
 * here), not fields. On top of that base this surface adds the **resolved
 * commercial context** every cross-tenant oversight screen needs and the
 * `return_requests` row cannot supply on its own: the owning tenant's name,
 * the order and its umbrella invoice, the customer, the vendor (null =
 * platform-owned), the currency, the payments that funded the order, and the
 * refunds this return produced.
 *
 * Every added key is `whenLoaded`-guarded, so the list endpoint (which loads
 * none of these relations) is unchanged.
 *
 * **No money arithmetic happens here.** `return_requests` has no money column
 * at all; every figure below is an unmodified verbatim string copied from the
 * order, the invoice, the order line, or the refund that owns it.
 */
class ReturnRequestResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                // Astrotomic-translatable — resolved through the accessor,
                // never a `tenant:id,code` column projection.
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ] : null),
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status?->value,
                'payment_status' => $this->order->payment_status?->value,
                'shipping_status' => $this->order->shipping_status?->value,
                'grand_total' => (string) $this->order->grand_total,
                'refunded_total' => (string) $this->order->refunded_total,
                'placed_at' => $this->order->placed_at,
                'paid_at' => $this->order->paid_at,
            ] : null),
            // Reached through the order (`orders.invoice_id`), which is
            // nullable — a pre-invoicing order yields null, not an error.
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
                'status' => $this->invoice->status?->value,
                'grand_total' => (string) $this->invoice->grand_total,
                'issued_at' => $this->invoice->issued_at,
                'paid_at' => $this->invoice->paid_at,
            ] : null),
            // Null vendor is meaningful: the order is platform-owned, not
            // "unknown".
            'vendor' => $this->whenLoaded('order', fn () => $this->order?->vendor ? [
                'id' => $this->order->vendor->id,
                'name' => $this->order->vendor->name,
                'slug' => $this->order->vendor->slug,
            ] : null),
            'currency' => $this->whenLoaded('order', fn () => $this->order?->currency ? [
                'id' => $this->order->currency->id,
                'code' => $this->order->currency->code,
                'name' => $this->order->currency->name,
                'symbol' => $this->order->currency->symbol,
            ] : null),
            'user_id' => $this->user_id,
            'customer' => $this->whenLoaded('order', fn () => $this->order?->user ? [
                'id' => $this->order->user->id,
                'name' => $this->order->user->name,
                'email' => $this->order->user->email,
                'phone' => $this->order->user->phone,
            ] : null),
            'exchange_order_id' => $this->exchange_order_id,
            'exchange_order' => $this->whenLoaded('exchangeOrder', fn () => $this->exchangeOrder ? [
                'id' => $this->exchangeOrder->id,
                'order_number' => $this->exchangeOrder->order_number,
            ] : null),
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            // The customer's own words.
            'reason' => $this->reason,
            'notes' => $this->notes,
            'requested_refund_method' => $this->requested_refund_method?->value,
            'refund_method' => $this->refund_method?->value,
            'refund_progress' => $this->refund_progress ? strtolower($this->refund_progress->name) : null,
            'reconciled_refund_id' => $this->reconciled_refund_id,
            'replacement_order' => ReplacementOrderResource::forReturn($this->resource),
            'refund_method_label' => $this->refund_method?->label(),
            // Raw morph columns stay — the resolved `approved_by` below is
            // additive, not a replacement.
            'approved_by_type' => $this->approved_by_type,
            'approved_by_id' => $this->approved_by_id,
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy ? [
                // snake_cased basename, never the PHP FQCN — matches the
                // client's shared actor-label resolver.
                'type' => Str::snake(class_basename($this->approvedBy)),
                'id' => $this->approvedBy->id,
                'name' => $this->approvedBy->name ?? null,
            ] : null),
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            // The tenant's justification — a different field from `reason`.
            'rejection_reason' => $this->rejection_reason,
            'received_at' => $this->received_at,
            'receipt_complete' => $this->hasFinalReceipt(),
            'cancelled_at' => $this->cancelled_at,
            'expired_at' => $this->expired_at,
            'expires_at' => $this->expires_at,
            'restocked_at' => $this->restocked_at,
            'refunded_at' => $this->refunded_at,
            'items' => ReturnItemResource::collection($this->whenLoaded('items')),
            'shipments' => ReturnShipmentResource::collection($this->whenLoaded('shipments')),
            'receipts' => ReturnReceiptResource::collection($this->whenLoaded('receipts')),
            'status_history' => ReturnStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            // Quantities are integers — the only totals this module is
            // allowed to compute.
            'quantity_requested_total' => $this->whenLoaded(
                'items',
                fn (): int => (int) $this->items->sum('quantity_requested'),
            ),
            'quantity_received_total' => $this->whenLoaded(
                'items',
                fn (): int => (int) $this->items->sum('quantity_received'),
            ),
            'items_count' => $this->whenCounted('items'),
            'shipments_count' => $this->whenCounted('shipments'),
            'status_history_count' => $this->whenCounted('statusHistory'),
            // The money trail, reusing the Payment module's admin projection
            // so every surface agrees on the shape. A checkout-originated
            // payment carries `invoice_id` with `order_id` NULL, so it hangs
            // off the umbrella invoice rather than the order — fall back to
            // it instead of showing "no payments" on a paid order.
            'payments' => $this->whenLoaded('order', fn () => PaymentResource::collection($this->resolvePayments())),
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Order payments, falling back to the umbrella invoice's payments.
     *
     * @return \Illuminate\Support\Collection<int, \Modules\Payment\App\Models\Payment>
     */
    private function resolvePayments()
    {
        $orderPayments = $this->order?->relationLoaded('payments')
            ? $this->order->payments
            : collect();

        if ($orderPayments->isNotEmpty()) {
            return $orderPayments;
        }

        $invoice = $this->relationLoaded('invoice') ? $this->invoice : null;

        return $invoice?->relationLoaded('payments') ? $invoice->payments : collect();
    }
}
