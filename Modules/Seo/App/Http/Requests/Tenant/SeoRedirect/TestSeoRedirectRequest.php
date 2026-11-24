<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoRedirect;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class TestSeoRedirectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['path' => ['required', 'string', 'max:8192']];
    }
}
