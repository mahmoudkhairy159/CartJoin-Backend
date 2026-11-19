<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementSetting;

use Illuminate\Http\Resources\Json\JsonResource;

class SettlementSettingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            // Selected column from TenantVendorSettlementSettingRepository's
            // tenant-scoped subquery, not a relation — so no whenLoaded().
            // Null when this tenant has no `tenant_vendors` row for the vendor
            // (and on the upsert response, which does not re-read); the
            // dashboard degrades to plain text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'currency_id' => $this->currency_id,
            'cadence' => $this->cadence?->value,
            'cadence_label' => $this->cadence?->label(),
            'timezone' => $this->timezone,
            'closing_day' => $this->closing_day,
            'payout_delay_days' => $this->payout_delay_days,
            'minimum_payout_amount' => (string) $this->minimum_payout_amount,
            'is_enabled' => $this->is_enabled,
            'schedule_closed_through' => $this->schedule_closed_through,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
