<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Tenant;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\TenantRoute\App\Enums\TenantRouteTypeEnum;

class GetVehicleModelsByRouteTypeRequest extends FormRequest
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
        $tenantId = $this->user('tenant-api')?->tenant_id;

        return [
            'contract_id' => [
                'required',
                'integer',
                Rule::exists('tenant_contracts', 'id')->where('tenant_id', $tenantId),
            ],
            'route_type' => [
                'required',
                'integer',
                Rule::in(TenantRouteTypeEnum::getValues()),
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
            'contract_id.required' => __('tenant::app.admin.tenants.validation.contract_required'),
            'contract_id.exists' => __('tenant::app.admin.tenants.validation.contract_not_found'),
            'route_type.required' => __('tenant::app.admin.tenants.validation.invalid_route_type'),
            'route_type.integer' => __('tenant::app.admin.tenants.validation.invalid_route_type'),
            'route_type.in' => __('tenant::app.admin.tenants.validation.invalid_route_type'),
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
