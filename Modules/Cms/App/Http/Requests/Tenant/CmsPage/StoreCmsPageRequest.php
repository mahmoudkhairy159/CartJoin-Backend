<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\ValidatesCmsPageSlugs;

class StoreCmsPageRequest extends BaseFormRequest
{
    use ValidatesCmsPageSlugs;

    /**
     * Per-locale slugs are optional — an omitted one is derived from that
     * locale's title, so a tenant only has to supply slugs when it wants to
     * override the derived value.
     */
    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $translation = $this->input($locale);

            if (! is_array($translation)) {
                continue;
            }

            if (empty($translation['slug']) && ! empty($translation['title'])) {
                $translation['slug'] = Str::slug((string) $translation['title']);
                $payload[$locale] = $translation;
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * tenant_id is intentionally absent — it is stamped from the authenticated
     * tenant guard by CmsPageService, never read from the body (Principle I).
     * `status` is absent too: pages always start as draft and move through the
     * dedicated publish/archive endpoints.
     */
    public function rules(): array
    {
        $rules = [
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('cms_pages', 'slug')
                    ->where('tenant_id', $this->resolvedTenantId()),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.title'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.content'] = ['nullable', 'string'];
            $rules[$locale.'.meta_title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.meta_description'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateTranslatedSlugUniqueness($v));
    }

    /**
     * Slug uniqueness is scoped to the caller's own tenant — slugs collide
     * across tenants by design.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
