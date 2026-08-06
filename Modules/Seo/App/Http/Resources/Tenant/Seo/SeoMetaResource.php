<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Resources\Tenant\Seo;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes the complete meta block (override-or-default, REQ-072-005). The
 * `json_ld` key is added by the controller when the caller asked for
 * structured data alongside the meta.
 */
class SeoMetaResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'entity_type' => $this->resource['entity_type'] ?? null,
            'entity_id' => $this->resource['entity_id'] ?? null,
            'title' => $this->resource['title'] ?? null,
            'description' => $this->resource['description'] ?? null,
            'keywords' => $this->resource['keywords'] ?? null,
            'canonical_url' => $this->resource['canonical_url'] ?? null,
            'og_image' => $this->resource['og_image'] ?? null,
            'og_image_url' => $this->resource['og_image_url'] ?? null,
            'noindex' => (bool) ($this->resource['noindex'] ?? false),
            'override_id' => $this->resource['override_id'] ?? null,
        ];
    }
}
