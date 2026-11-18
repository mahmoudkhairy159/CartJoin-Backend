<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateVendorLabelPolicyRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
