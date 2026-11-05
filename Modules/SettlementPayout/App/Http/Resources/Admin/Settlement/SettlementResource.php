<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Admin\Settlement;

use Illuminate\Http\Resources\Json\JsonResource;

class SettlementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            // Readable vendor reference — absent unless the controller
            // eager-loaded the (translatable) vendor relation.
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            'currency_id' => $this->currency_id,
            // Display-only — emitted only when the serving controller
            // eager-loaded `currency` (the admin surface does).
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'settlement_number' => $this->settlement_number,
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
            'gross_amount' => (string) $this->gross_amount,
            'commission_amount' => (string) $this->commission_amount,
            'net_amount' => (string) $this->net_amount,
            'carry_forward_amount' => (string) $this->carry_forward_amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'lines_count' => $this->whenHas('lines_count'),
            'lines_summary' => $this->whenHas('lines_summary'),
            'calculation_hash' => $this->calculation_hash,
            'closed_at' => $this->closed_at,
            'approved_at' => $this->approved_at,
            'disputed_at' => $this->disputed_at,
            'paid_at' => $this->paid_at,
            'approval_note' => $this->approval_note,
            'dispute_reason' => $this->dispute_reason,
            'failure_reason' => $this->failure_reason,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
