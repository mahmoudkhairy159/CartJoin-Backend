<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class EnableShippingProviderRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
