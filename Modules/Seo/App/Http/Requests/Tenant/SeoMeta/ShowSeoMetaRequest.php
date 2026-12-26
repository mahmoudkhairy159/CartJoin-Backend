<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoMeta;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Support\StorefrontSeoUrls;

class ShowSeoMetaRequest extends MetaEntityRequest
{
    public function rules(): array
    {
        return ['locale' => ['sometimes', 'required', 'string', Rule::in(StorefrontSeoUrls::LOCALES)]];
    }

    public function selectedLocale(): string
    {
        return $this->validated('locale', app()->getLocale());
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($validator->errors()->has('locale')) {
            throw new SeoValidationException(__('seo::app.errors.invalid-locale'), 'invalid_locale');
        }

        parent::failedValidation($validator);
    }
}
