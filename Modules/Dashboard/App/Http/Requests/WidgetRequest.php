<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class WidgetRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'string', 'in:today,7d,30d'],
            // Optional platform-admin scope: narrows every admin widget to one
            // tenant. Ignored on tenant/vendor surfaces, which resolve tenant
            // identity from context, never from the request.
            'tenantId' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:tenants,id'],
        ];
    }
}
