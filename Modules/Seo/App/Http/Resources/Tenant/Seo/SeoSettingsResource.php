<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Resources\Tenant\Seo;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes only the 6 `tenant_settings` SEO fields — never the whole
 * TenantSetting row (which holds unrelated tenant config).
 */
class SeoSettingsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'seo_google_analytics_id' => $this->resource->seo_google_analytics_id ?? null,
            'seo_google_tag_manager_id' => $this->resource->seo_google_tag_manager_id ?? null,
            'seo_facebook_pixel_id' => $this->resource->seo_facebook_pixel_id ?? null,
            'seo_robots_custom' => $this->resource->seo_robots_custom ?? null,
            'seo_noindex_out_of_stock' => (bool) ($this->resource->seo_noindex_out_of_stock ?? false),
            'seo_sitemap_change_frequency' => $this->resource->seo_sitemap_change_frequency ?? 'weekly',
            'inactive_fields' => [
                'seo_google_analytics_id',
                'seo_google_tag_manager_id',
                'seo_facebook_pixel_id',
                'seo_noindex_out_of_stock',
                'seo_sitemap_change_frequency',
            ],
        ];
    }
}
