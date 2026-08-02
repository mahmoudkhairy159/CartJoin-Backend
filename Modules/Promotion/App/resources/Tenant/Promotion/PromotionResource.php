<?php

declare(strict_types=1);

namespace Modules\Promotion\App\resources\Tenant\Promotion;

use Illuminate\Http\Resources\Json\JsonResource;

class PromotionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'type' => $this->type,
            'status' => $this->status?->value,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'priority' => $this->priority,
            'is_stackable' => $this->is_stackable,
            'rules' => PromotionRuleResource::collection($this->whenLoaded('rules')),
            'rewards' => PromotionRewardResource::collection($this->whenLoaded('rewards')),
            'created_by_id' => $this->created_by_id,
            'created_by_type' => $this->created_by_type,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
