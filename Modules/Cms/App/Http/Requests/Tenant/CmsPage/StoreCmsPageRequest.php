<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Cms\App\Traits\ValidatesCmsPageSlugs;

class StoreCmsPageRequest extends BaseFormRequest
{
    use ValidatesCmsPageSlugs;

    protected function prepareForValidation(): void
    {
        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            return;
        }

        $payload = [];
        $titles = [];
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $translation = $this->input($locale);
            $title = is_array($translation) ? ($translation['title'] ?? null) : null;
            if (! is_string($title) || trim($title) === '') {
                continue;
            }

            $titles[$locale] = $title;
            if (blank($translation['slug'] ?? null)) {
                $translation['slug'] = $this->generateSlug($tenantId, $title);
                $payload[$locale] = $translation;
            }
        }

        if ($titles !== [] && blank($this->input('slug'))) {
            $title = $titles[config('app.fallback_locale')] ?? reset($titles);
            $payload['slug'] = $this->generateSlug($tenantId, $title);
        }

        $this->merge($payload);
    }

    private function generateSlug(int $tenantId, string $title): string
    {
        $base = CmsPageSlug::fromTitle($title);
        $slug = $base;

        for ($suffix = 2; $this->slugTakenByAnotherPage($tenantId, $slug, null); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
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
                CmsPageSlug::RULE,
                Rule::unique('cms_pages', 'slug')
                    ->where('tenant_id', $this->resolvedTenantId()),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'blocks' => ['sometimes', 'array', 'max:40'],
            'blocks.*.block_id' => ['required', 'integer', 'min:1'],
            'blocks.*.sort_order' => ['required', 'integer', 'min:0'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.title'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['required', 'string', 'max:255', CmsPageSlug::RULE];
            $rules[$locale.'.content'] = ['nullable', 'string', 'max:150000'];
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
