<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\UserGroup;

use Illuminate\Http\Resources\Json\JsonResource;

class UserGroupResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'description' => $this->description,
            'is_default' => (bool) $this->is_default,
            'archived_at' => $this->archived_at?->toISOString(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'member_count' => $this->whenCounted('users'),
        ];
    }
}
