<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement;

use Illuminate\Http\Resources\Json\JsonResource;

class SettlementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            // Selected column from SettlementRepository's tenant-scoped
            // subquery, not a relation — so no whenLoaded(). Null when this
            // tenant has no `tenant_vendors` row for the vendor (possible on
            // historical rows); the dashboard degrades to plain text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'currency_id' => $this->currency_id,
            'can_approve' => $this->whenHas('can_approve'),
            'settlement_number' => $this->settlement_number,
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
            'gross_amount' => (string) $this->gross_amount,
            'commission_amount' => (string) $this->commission_amount,
            'net_amount' => (string) $this->net_amount,
            'carry_forward_amount' => (string) $this->carry_forward_amount,
            'balance_rolled_forward_at' => $this->balance_rolled_forward_at,
            'balance_rolled_forward_by_id' => $this->balance_rolled_forward_by_id,
            'balance_roll_forward_reason' => $this->balance_roll_forward_reason,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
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
