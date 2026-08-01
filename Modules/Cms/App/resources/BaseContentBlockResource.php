<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseContentBlockResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'key' => $this->key,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'is_active' => $this->is_active,

            // Current-locale value, resolved by astrotomic (REQ-043-002).
            'content' => $this->content,

            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
