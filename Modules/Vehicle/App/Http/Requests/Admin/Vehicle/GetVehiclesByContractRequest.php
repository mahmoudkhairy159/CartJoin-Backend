<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Http\Requests\Admin\Vehicle;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\TripRequestTypeEnum;

class GetVehiclesByContractRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('ignore_contract_vehicle_rules')) {
            $this->merge(['ignore_contract_vehicle_rules' => 0]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contract_id' => [
                'required',
                'integer',
                Rule::exists('tenant_contracts', 'id'),
            ],
            'type' => [
                'required',
                'integer',
                Rule::in(TripRequestTypeEnum::getValues()),
            ],
            'ignore_contract_vehicle_rules' => [
                'required',
                'integer',
                'in:0,1',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'contract_id.required' => __('vehicle::app.validation.contract_required'),
            'contract_id.exists' => __('vehicle::app.validation.contract_not_found'),
            'type.required' => __('vehicle::app.validation.invalid_type'),
            'type.integer' => __('vehicle::app.validation.invalid_type'),
            'type.in' => __('vehicle::app.validation.invalid_type'),
            'ignore_contract_vehicle_rules.required' => __('app.validation-error'),
            'ignore_contract_vehicle_rules.integer' => __('app.validation-error'),
            'ignore_contract_vehicle_rules.in' => __('app.validation-error'),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('app.validation-error'),
            'statusCode' => 422,
        ], 422));
    }
}
