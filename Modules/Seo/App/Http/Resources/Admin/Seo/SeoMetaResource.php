<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Resources\Admin\Seo;

use Illuminate\Http\Resources\Json\JsonResource;

class SeoMetaResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => (int) $this->tenant_id,
            'entity_type' => $this->entity_type?->slug(),
            'entity_type_label' => $this->entity_type?->label(),
            'entity_id' => (int) $this->entity_id,
            'locale' => $this->locale,
            'title' => $this->title,
            'description' => $this->description,
            'canonical_url' => $this->canonical_url,
            'noindex' => $this->noindex,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
