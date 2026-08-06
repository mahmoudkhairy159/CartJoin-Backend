<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoSettings;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * The 6 `tenant_settings` SEO fields (REQ-072-003 settings surface).
 * `tenant_id` comes from resolved context, never the body.
 */
class UpdateSeoSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'seo_google_analytics_id' => ['nullable', 'string', 'max:50'],
            'seo_google_tag_manager_id' => ['nullable', 'string', 'max:50'],
            'seo_facebook_pixel_id' => ['nullable', 'string', 'max:50'],
            'seo_robots_custom' => ['nullable', 'string', 'max:5000'],
            'seo_noindex_out_of_stock' => ['sometimes', 'boolean'],
            'seo_sitemap_change_frequency' => ['nullable', 'string', 'in:daily,weekly,monthly'],
        ];
    }
}
