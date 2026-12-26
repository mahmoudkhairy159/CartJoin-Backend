<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceList;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;

class PriceListVersionResource extends JsonResource
{
    public function toArray($request): array
    {
        $policy = app(PriceListPolicyInterface::class);
        $state = match (true) {
            $this->published_at === null => 'draft',
            $this->cancelled_at !== null => 'cancelled',
            $this->activates_at?->isFuture() => 'scheduled',
            default => $policy->effectiveState($this->resource),
        };

        return [
            'id' => $this->id,
            'price_list_id' => $this->price_list_id,
            'revision' => $this->revision,
            'name' => $this->name,
            'currency_id' => $this->currency_id,
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'audience_type' => $this->audience_type?->value,
            'user_group_id' => $this->user_group_id,
            'company_id' => $this->company_id,
            'location_id' => $this->location_id,
            'channel_id' => $this->channel_id,
            'user_group_name' => $this->whenLoaded('userGroup', fn () => $policy->loadedGroupName($this->resource)),
            'is_active' => $this->is_active,
            'priority' => $this->priority,
            'percentage_adjustment' => $this->percentage_adjustment,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'activates_at' => $this->activates_at?->toISOString(),
            'published_at' => $this->published_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'effective_state' => $state,
            'items_count' => $this->whenCounted('items'),
        ];
    }
}
