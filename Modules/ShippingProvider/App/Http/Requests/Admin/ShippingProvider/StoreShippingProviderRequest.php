<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class StoreShippingProviderRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', Rule::unique((new ShippingProvider)->getTable(), 'code')],
            'name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'supports_labels' => ['sometimes', 'boolean'],
            'supports_tracking' => ['sometimes', 'boolean'],
        ];
    }
}
