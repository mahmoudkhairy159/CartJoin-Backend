<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Vendor\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    /**
     * Vendor-redacted resource — omits internal settlement/gateway detail
     * (reason, failure_reason, provider_refund_id) that vendors don't need
     * to see and that could leak dispute/gateway internals beyond their
     * own scope. This is a structural omission, not conditional redaction.
     *
     * `items` is loaded vendor-scoped by RefundService::findForVendor(), so
     * `vendor_amount` — the part of this refund that touches THIS vendor — is
     * the number a vendor should reconcile against. `amount` is the whole
     * header, which on a multi-vendor order also covers other vendors' lines.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'amount' => (string) $this->amount,
            'currency_id' => $this->currency_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'settled_at' => $this->settled_at,
            'vendor_amount' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd(
                    $carry,
                    bcadd((string) $item->amount, (string) $item->tax_amount, 2),
                    2,
                ),
                '0.00',
            )),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
