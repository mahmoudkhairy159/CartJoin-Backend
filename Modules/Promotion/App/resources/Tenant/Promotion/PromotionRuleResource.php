<?php

declare(strict_types=1);

namespace Modules\Promotion\App\resources\Tenant\Promotion;

use Illuminate\Http\Resources\Json\JsonResource;

class PromotionRuleResource extends JsonResource
{
    public function toArray($request): array
    {
        $payload = $this->resource->getRawOriginal('payload_json');

        return [
            'id' => $this->id,
            'condition_type' => $this->condition_type,
            'payload_json' => is_string($payload) ? json_decode($payload, flags: JSON_THROW_ON_ERROR) : null,
        ];
    }
}
