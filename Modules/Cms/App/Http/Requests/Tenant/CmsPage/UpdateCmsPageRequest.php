<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\ValidatesCmsPageSlugs;

class UpdateCmsPageRequest extends BaseFormRequest
{
    use ValidatesCmsPageSlugs;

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
     * Every field is optional so a caller can patch one locale without
     * resending the rest. `status` is not accepted here — lifecycle changes
     * go through the publish/archive endpoints, which enforce the allowed
     * transitions (REQ-043-001).
     */
    public function rules(): array
    {
        $rules = [
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('cms_pages', 'slug')
                    ->where('tenant_id', $this->resolvedTenantId())
                    ->ignore($this->route('id')),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.title'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.content'] = ['nullable', 'string'];
            $rules[$locale.'.meta_title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.meta_description'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateTranslatedSlugUniqueness(
            $v,
            (int) $this->route('id'),
        ));
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
