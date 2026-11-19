<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

final class BostaRemittanceLineResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'binding_id' => (int) $this->binding_id,
            'tracking_number' => $this->tracking_number,
            'transfer_reference' => $this->transfer_reference,
            'collected_amount' => $this->collected_amount,
            'fee_amount' => $this->fee_amount,
            'net_amount' => $this->net_amount,
            'currency' => 'EGP',
            'transferred_at' => $this->transferred_at->toDateString(),
            'status' => strtolower($this->status->name),
            'review_reason' => $this->review_reason ? strtolower($this->review_reason->name) : null,
            'order_id' => $this->order_id === null ? null : (int) $this->order_id,
            'payment_id' => $this->payment_id === null ? null : (int) $this->payment_id,
            'checked_at' => $this->checked_at->toIso8601String(),
        ];
    }
}
