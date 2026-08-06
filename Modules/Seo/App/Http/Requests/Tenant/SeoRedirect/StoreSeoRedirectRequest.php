<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoRedirect;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Seo\App\Enums\SeoRedirectType;

/**
 * REQ-072-001 — create a tenant redirect. `tenant_id` comes from resolved
 * context, never the body. Chain collapse + loop prevention run in the
 * service, not here.
 */
class StoreSeoRedirectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'from_path' => ['required', 'string', 'max:500'],
            'to_path' => ['required', 'string', 'max:500'],
            'type' => ['required', 'integer', 'in:'.implode(',', SeoRedirectType::getValues())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
