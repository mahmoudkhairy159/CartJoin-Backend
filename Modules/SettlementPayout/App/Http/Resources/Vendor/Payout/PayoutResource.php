<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Vendor\Payout;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only vendor view of a payout. Destination is always masked; internal
 * failure/hold audit context is omitted.
 */
class PayoutResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'settlement_id' => $this->settlement_id,
            'payout_number' => $this->payout_number,
            'currency_id' => $this->currency_id,
            'destination_snapshot' => $this->destination_snapshot,
            'amount' => (string) $this->amount,
            'provider' => $this->provider,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'transferred_at' => $this->transferred_at,
            'paid_at' => $this->paid_at,
        ];
    }
}
