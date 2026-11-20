<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Tenant\CreditNote;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseCreditNoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'credit_note_number' => $this->credit_note_number,
            'invoice_id' => $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            // BE-2 item 3: the credit note's source. `refund_id` is null for
            // order-cancellation notes (which carry the cancelled order in
            // `source_id` instead).
            'source_type' => $this->source_type?->value,
            'source_type_label' => $this->source_type?->label(),
            'source_id' => $this->source_id,
            'refund_id' => $this->refund_id,
            'subtotal' => (string) $this->subtotal,
            'shipping_total' => (string) ($this->shipping_total ?? '0.00'),
            'tax_total' => (string) $this->tax_total,
            'grand_total' => (string) $this->grand_total,
            'issued_at' => $this->issued_at,
            'pdf_ready' => ! empty($this->pdf_path),
            'created_at' => $this->created_at,
        ];
    }
}
