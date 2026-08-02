<?php

declare(strict_types=1);

namespace Modules\Promotion\App\resources\Tenant\Promotion;

use Illuminate\Http\Resources\Json\JsonResource;

class PromotionRuleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'condition_type' => $this->condition_type,
            'payload_json' => $this->payload_json,
        ];
    }
}
