<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Payout\PayoutResource;

/**
 * Read-only vendor view of a settlement. Omits tenant-internal audit fields.
 */
class SettlementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'settlement_number' => $this->settlement_number,
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
            'gross_amount' => (string) $this->gross_amount,
            'commission_amount' => (string) $this->commission_amount,
            'net_amount' => (string) $this->net_amount,
            'carry_forward_amount' => (string) $this->carry_forward_amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'closed_at' => $this->closed_at,
            'approved_at' => $this->approved_at,
            'paid_at' => $this->paid_at,
            'lines' => SettlementLineResource::collection($this->whenLoaded('lines')),
            'payouts' => PayoutResource::collection($this->whenLoaded('payouts')),
        ];
    }
}
