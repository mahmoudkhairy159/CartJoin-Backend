<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\ContentBlock;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Enums\ContentBlockType;
use Modules\Cms\App\Rules\CmsUrlRule;

class StoreContentBlockRequest extends BaseFormRequest
{
    /**
     * tenant_id is stamped from the authenticated guard, never accepted here.
     * Keys are snake_case machine identifiers (e.g. `footer_text`) and are
     * unique per tenant, not globally.
     */
    public function rules(): array
    {
        $rules = [
            'key' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('content_blocks', 'key')
                    ->where('tenant_id', $this->resolvedTenantId()),
            ],
            'type' => ['nullable', 'integer', Rule::in(ContentBlockType::getValues())],
            'is_active' => ['nullable', 'in:0,1'],
            'image_url' => ['nullable', 'string', 'max:2048', new CmsUrlRule(httpsOnly: true)],
            'link_url' => ['nullable', 'string', 'max:2048', new CmsUrlRule],
            'product_ids' => ['nullable', 'array', 'list', 'max:12'],
            'product_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.content'] = ['nullable', 'string', 'max:32000'];
            $rules[$locale.'.title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.body'] = ['nullable', 'string', 'max:32000'];
            $rules[$locale.'.image_alt'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.cta_label'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
