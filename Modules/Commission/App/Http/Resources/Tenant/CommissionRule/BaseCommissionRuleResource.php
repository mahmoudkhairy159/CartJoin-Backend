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
            'currency_id' => $this->currency_id,
            'fixed_amount' => $this->fixed_amount,
            'minimum_amount' => $this->minimum_amount,
            'effective_from' => $this->effective_from?->toIso8601ZuluString(),
            'effective_until' => $this->effective_until?->toIso8601ZuluString(),
            'replaces_rule_id' => $this->replaces_rule_id,
            'has_successor' => (bool) $this->has_successor,
            'window_status' => $this->windowStatus(),
        ];
    }
}
