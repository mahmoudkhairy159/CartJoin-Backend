<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Vendor\Invoice;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-redacted resource — omits `billing_snapshot.email`/`phone` and any
 * other buyer PII; buyer name + shipping-region-level address only
 * (REQ-078-013). Structural omission, not conditional redaction: fields that
 * a vendor should never see are simply never selected out of the snapshot.
 */
class BaseInvoiceResource extends JsonResource
{
    public function toArray($request): array
    {
        $billing = (array) ($this->billing_snapshot ?? []);

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'issued_at' => $this->issued_at,
            'buyer' => [
                'name' => $billing['name'] ?? null,
                'address_line_1' => $billing['address_line_1'] ?? null,
                'address_line_2' => $billing['address_line_2'] ?? null,
                'city' => $billing['city'] ?? null,
                'state' => $billing['state'] ?? null,
                'country' => $billing['country'] ?? null,
                'postal_code' => $billing['postal_code'] ?? null,
            ],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'sku' => $item->sku,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_total' => (string) $item->line_total,
            ])),
        ];
    }
}
