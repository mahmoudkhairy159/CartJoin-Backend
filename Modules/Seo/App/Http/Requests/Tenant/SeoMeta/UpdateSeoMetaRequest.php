<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoMeta;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-072-005 — upsert an entity's SEO meta override. `tenant_id`,
 * `entity_type`, and `entity_id` come from route/context, never the body.
 */
class UpdateSeoMetaRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'string', 'max:500'],
            'noindex' => ['sometimes', 'boolean'],
        ];
    }
}
