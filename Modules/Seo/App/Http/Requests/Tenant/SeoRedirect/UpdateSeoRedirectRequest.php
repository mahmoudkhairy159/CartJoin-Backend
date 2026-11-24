<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoRedirect;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Seo\App\Enums\SeoRedirectType;

class UpdateSeoRedirectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'from_path' => ['sometimes', 'string', 'max:255'],
            'to_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'target_product_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'type' => ['sometimes', 'integer', 'in:'.implode(',', SeoRedirectType::getValues())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
