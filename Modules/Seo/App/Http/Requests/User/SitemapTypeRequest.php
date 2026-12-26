<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Seo\App\Support\SitemapArtifacts;

final class SitemapTypeRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return ['v' => ['nullable', 'string', 'regex:/^'.SitemapArtifacts::VERSION_PATTERN.'$/D']];
    }

    protected function failedValidation(Validator $validator): void
    {
        abort(404, __('seo::app.public.sitemap-not-generated'));
    }
}
