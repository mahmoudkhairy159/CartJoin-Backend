<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Resources\Admin\Seo;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cross-tenant oversight resource — includes `tenant_id` explicitly so the
 * platform admin can see which tenant owns each redirect.
 */
class SeoRedirectResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => (int) $this->tenant_id,
            'from_path' => $this->from_path,
            'to_path' => $this->to_path,
            'authored_to_path' => $this->authored_to_path ?? ($this->target_product_id === null ? $this->to_path : null),
            'target_product_id' => $this->target_product_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'is_active' => (bool) $this->is_active,
            'hit_count' => (int) $this->hit_count,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
