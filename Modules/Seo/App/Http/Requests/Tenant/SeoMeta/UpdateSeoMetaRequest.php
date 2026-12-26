<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoMeta;

/**
 * REQ-072-005 — upsert an entity's SEO meta override. `tenant_id`,
 * `entity_type`, and `entity_id` come from route/context, never the body.
 */
class UpdateSeoMetaRequest extends ShowSeoMetaRequest
{
    public function validationData(): array
    {
        // Only an explicit query locale selects a translated override.
        $data = $this->except('locale');
        if ($this->query->has('locale')) {
            $data['locale'] = $this->query('locale');
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'og_image' => ['nullable', 'string', 'max:255'],
            'canonical_url' => ['nullable', 'string', 'max:255'],
            'noindex' => ['nullable', 'boolean'],
        ];
    }
}
