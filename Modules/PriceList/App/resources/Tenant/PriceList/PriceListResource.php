<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceList;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\resources\Tenant\PriceListItem\PriceListItemResource;

class PriceListResource extends JsonResource
{
    public function toArray($request): array
    {
        $policy = app(PriceListPolicyInterface::class);
        $effective = $this->relationLoaded('effectiveVersion') ? $this->effectiveVersion : null;
        $header = $effective ?? $this->resource;
        $tenantId = (int) $this->tenant_id;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->whenLoaded('tenant', fn () => $this->tenant?->name),
            'user_group_id' => $header->user_group_id,
            'user_group_name' => $this->when($header->relationLoaded('userGroup'), fn () => $policy->loadedGroupName($header)),
            'name' => $header->name,
            'currency_id' => $header->currency_id,
            'currency_code' => $this->when($header->relationLoaded('currency'), fn () => $header->currency?->code),
            'audience_type' => $header->audience_type?->value,
            'priority' => (int) $header->priority,
            'priority_selection_enabled' => $policy->isPrioritySelectionEnabled($tenantId)
                || app(ContractCatalogInterface::class)->enabled($tenantId)
                || ($header->audience_type === PriceListAudience::CUSTOMER_GROUP
                    && ! $policy->usesLegacyGroupSelection($tenantId)),
            'revision' => (int) $this->revision,
            'versioned' => (int) ($this->versions_count ?? 0) > 0,
            'active_version_id' => $effective?->id,
            'company_id' => $effective?->company_id,
            'location_id' => $effective?->location_id,
            'channel_id' => $effective?->channel_id,
            'percentage_adjustment' => $effective?->percentage_adjustment,
            'is_active' => (bool) $header->is_active,
            'effective_state' => $policy->effectiveState($header),
            'valid_from' => $header->valid_from?->toDateString(),
            'valid_to' => $header->valid_to?->toDateString(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'items' => PriceListItemResource::collection($this->whenLoaded('items')),
            'items_count' => $effective?->items_count ?? $this->whenCounted('items'),
        ];
    }
}
