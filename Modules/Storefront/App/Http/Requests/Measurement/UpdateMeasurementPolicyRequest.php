<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Measurement;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateMeasurementPolicyRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'expected_version' => ['required', 'integer', 'min:1'], 'tenant_id' => ['prohibited']];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
