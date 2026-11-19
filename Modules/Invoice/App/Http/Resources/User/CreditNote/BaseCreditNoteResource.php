<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\User\CreditNote;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseCreditNoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'credit_note_number' => $this->credit_note_number,
            'invoice_id' => $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            'currency' => $this->whenLoaded('invoice', fn () => $this->invoice?->currency?->code),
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
