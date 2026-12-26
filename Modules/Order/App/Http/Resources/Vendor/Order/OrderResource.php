<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Vendor\Order;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Payment\App\Http\Resources\Vendor\Payment\PaymentResource;

class OrderResource extends JsonResource
{
    /**
     * Vendor PII-redacted resource.
     * Exposes only buyer name + shipping address — NEVER email or phone.
     * This is a structural omission, not a conditional redaction.
     *
     * Line-item redaction is NOT performed here: `items` is serialized as
     * loaded, and the vendor-scoped constraint is applied upstream by
     * `OrderService::findOneForVendor()` / the `vendorId` list filter, which
     * eager-load `items` already restricted to `vendor_id = <caller>`.
     * Keeping the constraint in the query (rather than filtering here) means
     * a sibling vendor's lines are never fetched into memory at all — and it
     * mirrors `InvoiceRepository::vendorScopedItemsRelation()`. Any new
     * vendor-facing read MUST load items through one of those paths.
     *
     * MONEY — two distinct scopes ship side by side, never interchangeable:
     *
     *  - `subtotal` / `discount_total` / `coupon_discount` / `tax_total` /
     *    `shipping_total` / `grand_total` are the WHOLE order header. On a
     *    multi-vendor order they also cover other vendors' lines, so a vendor
     *    must NOT read its payout off `grand_total`.
     *  - `vendor_*` are computed with bcmath (scale 2) over the vendor's OWN
     *    `items` only — the same vendor-constrained collection described
     *    above — mirroring `Refund\...\Vendor\Refund\RefundResource::
     *    $vendor_amount`. They are the figures a vendor reconciles against.
     *    They are `whenLoaded('items')` and therefore absent, not zero, when
     *    items were not loaded.
     *
     * Both sets are emitted so the UI can label each honestly. Neither the
     * names nor the values of the header fields changed.
     */
    public function toArray($request): array
    {
        return [
            'is_guest_checkout' => (bool) $this->is_guest_checkout,
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'order_number' => $this->order_number,
            'can_cancel' => app(OrderServiceInterface::class)->mayCancel($this->resource, Auth::guard('vendor-api')->user()),
            'status' => $this->status?->value,
            'settlement_review_at' => $this->settlement_review_at,
            'status_label' => $this->status?->label(),
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->label(),
            'shipping_status' => $this->shipping_status?->value,
            'shipping_status_label' => $this->shipping_status?->label(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_discount' => $this->coupon_discount,
            'coupon_shipping_discount' => $this->coupon_shipping_discount,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'shipping_charges' => $this->shippingCharges(),
            'grand_total' => $this->grand_total,
            // Order-level tender + refund figures (plain `orders` columns) —
            // they describe how the customer settled the invoice, mirroring
            // the admin resource. `payable_total` is the tender target;
            // `gift_card_total` / `wallet_total` / `external_payment_due`
            // break it down by tender source; `refunded_total` is whole-order
            // (one order = one vendor, so it is this vendor's refunds).
            'payable_total' => $this->payable_total,
            'gift_card_total' => $this->gift_card_total,
            'wallet_total' => $this->wallet_total,
            'external_payment_due' => $this->external_payment_due,
            'refunded_total' => $this->refunded_total,
            'paid_at' => $this->paid_at,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            // Σ(unit_price × quantity) over this vendor's lines — gross of
            // line discount, exclusive of tax.
            'vendor_subtotal' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd(
                    $carry,
                    bcmul((string) $item->unit_price, (string) (int) $item->quantity, 2),
                    2,
                ),
                '0.00',
            )),
            // Σ(unit_discount × quantity) — `unit_discount` is PER UNIT.
            'vendor_discount_total' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd(
                    $carry,
                    bcmul((string) $item->unit_discount, (string) (int) $item->quantity, 2),
                    2,
                ),
                '0.00',
            )),
            // Σ(tax_amount × quantity). `order_items.tax_amount` is a PER-UNIT
            // figure, not the whole line's tax: `Invoice\...\CheckoutService`
            // documents it at :334, snapshots it into `order_items` unchanged
            // at :646-671, and multiplies by quantity to reach the order tax
            // at :438. Summing it unmultiplied under-counts every line whose
            // quantity is greater than one.
            'vendor_tax_total' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd(
                    $carry,
                    bcmul((string) $item->tax_amount, (string) (int) $item->quantity, 2),
                    2,
                ),
                '0.00',
            )),
            // Σ(line_total). `order_items.line_total` is the customer-paid,
            // TAX-INCLUSIVE line amount (see OrderService::captureWalletTender)
            // — do not add vendor_tax_total to it. Order-level shipping and
            // coupon discount are NOT included: they are not line-attributed,
            // so they stay in the header fields above.
            'vendor_total' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) $item->line_total, 2),
                '0.00',
            )),
            'coupon_code' => $this->coupon_code,
            'placed_at' => $this->placed_at,
            // PII-redacted buyer info: only name + shipping address
            'buyer_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'shipping_address' => $this->whenLoaded('addresses', fn () => $this->shippingAddress()),
            // Already vendor-scoped by the loading query — see the class docblock.
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
            // Money trail for this order (one order = one vendor, so these
            // payments all belong to the caller). Serialized through the
            // vendor `PaymentResource`, which redacts gateway intent /
            // transaction identifiers and raw gateway metadata.
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)),
            // Umbrella invoice reference (079-multi-vendor-checkout). The
            // vendor invoice surface (`invoices.show`) re-scopes lines to
            // `invoice_items.vendor_id`, so exposing the id is safe.
            'invoice_id' => $this->resource->relationLoaded('invoice') ? $this->invoice?->id : $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            'status_history' => $this->whenLoaded('statusHistory'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function shippingAddress(): ?OrderAddressResource
    {
        $original = $this->addresses->where('type', 'shipping')->first();
        if (! $original) {
            return null;
        }

        $tenantId = (int) $this->tenant_id;
        if (app(TenantContextInterface::class)->id() === $tenantId) {
            $current = app(EffectiveShippingAddressInterface::class)->forOrder($tenantId, (int) $this->id);
            if ($current !== null) {
                $effective = clone $original;
                $effective->forceFill($current);

                return new OrderAddressResource($effective);
            }
        }

        return new OrderAddressResource($original);
    }
}
