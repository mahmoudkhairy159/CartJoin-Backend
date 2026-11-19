<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceList;

use Illuminate\Http\Resources\Json\JsonResource;

final class VendorPriceListProposalResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'price_list_version_id' => $this->price_list_version_id,
            'vendor_id' => $this->vendor_id,
            'variant_id' => $this->variant_id,
            'state' => $this->state->value,
            'unit_floor' => $this->unit_floor,
            'allow_stacking' => $this->allow_stacking,
            'funding_owner' => $this->funding_owner->value,
            'tenant_funding_per_unit' => $this->tenant_funding_per_unit,
            'terms' => $this->terms,
            'decided_at' => $this->decided_at?->toISOString(),
        ];
    }
}
