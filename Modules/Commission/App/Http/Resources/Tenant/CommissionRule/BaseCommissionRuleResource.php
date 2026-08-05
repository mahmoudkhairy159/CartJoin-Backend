<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\CommissionRule;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseCommissionRuleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'value' => (string) $this->value,
            'priority' => $this->priority,
            'status' => $this->status?->value,
        ];
    }
}
