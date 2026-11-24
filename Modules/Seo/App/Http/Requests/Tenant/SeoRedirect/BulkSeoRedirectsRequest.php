<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoRedirect;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BulkSeoRedirectsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'action' => ['required', 'string', 'in:disable,delete'],
        ];
    }
}
