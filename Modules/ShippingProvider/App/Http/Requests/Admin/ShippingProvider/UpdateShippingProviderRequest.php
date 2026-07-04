<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class UpdateShippingProviderRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $providerId = $this->route('id');

        return [
            'code' => ['sometimes', 'string', 'max:64', Rule::unique((new ShippingProvider)->getTable(), 'code')->ignore($providerId)],
            'name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'supports_labels' => ['sometimes', 'boolean'],
            'supports_tracking' => ['sometimes', 'boolean'],
        ];
    }
}
