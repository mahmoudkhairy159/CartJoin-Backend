<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\TenantContract;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\ContractTypeEnum;
use Modules\Tenant\App\Enums\ContractVehicleTypeSectionEnum;
use Modules\Tenant\App\Enums\PaymentTermsEnum;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\TenantBranch;

class UpdateTenantContractRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Tenant: select existing OR create new (exactly one must be provided — enforced in after())
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'new_tenant' => ['nullable', 'array'],
            'new_tenant.en.name' => ['required_with:new_tenant', 'string', 'max:255'],
            'new_tenant.ar.name' => ['required_with:new_tenant', 'string', 'max:255'],
            'new_tenant.code' => ['nullable', 'string', 'max:255', 'unique:tenants,code'],
            'new_tenant.type' => ['required_with:new_tenant', 'integer', Rule::in(TenantTypeEnum::getValues())],
            'new_tenant.status' => ['required_with:new_tenant', 'in:0,1'],
            'new_tenant.email' => ['nullable', 'email', 'max:255', 'unique:tenants,email'],
            'new_tenant.phone' => ['required_with:new_tenant', 'regex:/^\+\d{10,15}$/', 'unique:tenants,phone'],
            'new_tenant.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],

            // Contract fields
            'contract_type' => ['required', 'integer', Rule::in(ContractTypeEnum::getValues())],
            'number_of_routes' => $this->conditionalRouteFields(),
            'payment_terms' => ['required', 'integer', Rule::in(PaymentTermsEnum::getValues())],
            'driver_stop_seconds' => $this->conditionalRouteFields(),
            'cancellation_minutes' => $this->conditionalRouteFields(),
            'confirmation_hours' => $this->conditionalRouteFieldNullable(),
            'allow_dynamic_requests' => ['required', 'in:0,1'],
            'allow_unlimited_dynamic_requests' => ['required', 'in:0,1'],
            'dynamic_requests_count' => $this->dynamicRequestsCountRules(),
            'dynamic_driver_stop_seconds' => $this->dynamicDriverStopSecondsRules(),
            'allow_unlimited_dynamic_driver_stop_seconds' => ['required', 'in:0,1'],
            'dynamic_cancellation_minutes' => $this->dynamicCancellationMinutesRules(),
            'allow_cancel_of_dynamic_requests' => ['required', 'in:0,1'],
            'allow_additional_requests' => ['required', 'in:0,1'],
            'allow_unlimited_additional_requests' => ['required', 'in:0,1'],
            'additional_requests_count' => $this->additionalRequestsCountRules(),
            'additional_driver_stop_seconds' => $this->additionalDriverStopSecondsRules(),
            'allow_unlimited_additional_driver_stop_seconds' => ['required', 'in:0,1'],
            'additional_cancellation_minutes' => $this->additionalCancellationMinutesRules(),
            'allow_cancel_of_additional_requests' => ['required', 'in:0,1'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],

            // Supervisors: select existing admin IDs and/or create new (enforced in after())
            'supervisor_ids' => ['nullable', 'array'],
            'supervisor_ids.*' => ['integer', 'exists:admins,id'],
            'new_supervisors' => ['nullable', 'array'],
            'new_supervisors.*.role_id' => ['required_with:new_supervisors', 'integer', 'exists:roles,id'],
            'new_supervisors.*.name' => ['required_with:new_supervisors', 'string', 'min:6', 'max:256'],
            'new_supervisors.*.username' => ['nullable', 'string', 'min:6', 'max:256', 'unique:admins,username'],
            'new_supervisors.*.email' => ['required_with:new_supervisors', 'email', 'unique:admins,email'],
            'new_supervisors.*.phone' => ['required_with:new_supervisors', 'regex:/^\+\d{10,15}$/', 'unique:admins,phone'],
            'new_supervisors.*.password' => ['required_with:new_supervisors', 'string', 'min:8', 'max:256', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
            'new_supervisors.*.birth_date' => ['nullable', 'date', 'before:today'],
            'new_supervisors.*.status' => ['required_with:new_supervisors', 'in:0,1'],
            'new_supervisors.*.blocked' => ['required_with:new_supervisors', 'in:0,1'],
            'new_supervisors.*.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:5000'],

            // Branches: select existing IDs OR create new inline (can mix both)
            'branches' => ['nullable', 'array'],
            'branches.*' => ['integer', 'exists:tenant_branches,id'],
            'new_branches' => ['nullable', 'array'],
            'new_branches.*.en.name' => ['required', 'string', 'max:255'],
            'new_branches.*.ar.name' => ['required', 'string', 'max:255'],
            'new_branches.*.address' => ['required', 'string', 'max:5000'],
            'new_branches.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'new_branches.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'new_branches.*.phone' => ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255'],
            'new_branches.*.email' => ['nullable', 'email', 'max:255'],

            // Vehicle types (with optional existing ID for updates)
            'vehicle_types' => ['nullable', 'array'],
            'vehicle_types.*.id' => ['nullable', 'integer', 'exists:contract_vehicle_types,id'],
            'vehicle_types.*.section' => ['required', 'integer', Rule::in(ContractVehicleTypeSectionEnum::getValues())],
            'vehicle_types.*.vehicle_model_id' => ['required', 'integer', 'exists:vehicle_models,id'],
            'vehicle_types.*.year_from' => ['nullable', 'integer', 'digits:4'],
            'vehicle_types.*.year_to' => ['nullable', 'integer', 'digits:4', 'gte:vehicle_types.*.year_from'],
            'vehicle_types.*.capacity' => ['nullable', 'integer', 'min:0'],

            // Additional requests (with optional existing ID for updates)
            'additional_requests' => $this->additionalRequestsRules(),
            'additional_requests.*.id' => ['nullable', 'integer', 'exists:contract_additional_requests,id'],
            'additional_requests.*.pickup_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'additional_requests.*.pickup_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'additional_requests.*.pickup_address' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.destination_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'additional_requests.*.destination_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'additional_requests.*.destination_address' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.allowed_km' => ['required', 'numeric', 'min:0'],
            'additional_requests.*.allowed_hours' => ['required', 'numeric', 'min:0'],
            'additional_requests.*.extra_km_price' => ['required', 'numeric', 'min:0'],
            'additional_requests.*.extra_hour_price' => ['required', 'numeric', 'min:0'],
            'additional_requests.*.fixed_price' => ['required', 'numeric', 'min:0'],
            'additional_requests.*.en.name' => ['required', 'string', 'max:255'],
            'additional_requests.*.ar.name' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.en.pickup_name' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.en.destination_name' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.ar.pickup_name' => ['nullable', 'string', 'max:255'],
            'additional_requests.*.ar.destination_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function isFixedContractType(): bool
    {
        return in_array(
            (int) $this->input('contract_type'),
            [ContractTypeEnum::FIXED_ROUTE->value, ContractTypeEnum::FIXED_DESTINATION->value],
            true
        );
    }

    private function conditionalRouteFields(): array
    {
        return $this->isFixedContractType()
            ? ['required', 'integer', 'min:0']
            : ['nullable', 'integer', 'min:0'];
    }

    private function conditionalRouteFieldNullable(): array
    {
        return ['nullable', 'integer', 'min:0'];
    }

    private function isDynamicEnabled(): bool
    {
        $isDynamic = (int) $this->input('contract_type') === ContractTypeEnum::DYNAMIC_ROUTE->value;
        $allowDynamic = (int) $this->input('allow_dynamic_requests') === 1;

        return $isDynamic || $allowDynamic;
    }

    private function isAdditionalEnabled(): bool
    {
        return (int) $this->input('allow_additional_requests') === 1;
    }

    private function dynamicRequestsCountRules(): array
    {
        if (! $this->isDynamicEnabled()) {
            return ['nullable', 'integer', 'min:0'];
        }

        return (int) $this->input('allow_unlimited_dynamic_requests') === 1
            ? ['nullable', 'integer', 'min:0']
            : ['required', 'integer', 'min:0'];
    }

    private function dynamicDriverStopSecondsRules(): array
    {
        if (! $this->isDynamicEnabled()) {
            return ['nullable', 'integer', 'min:0'];
        }

        return (int) $this->input('allow_unlimited_dynamic_driver_stop_seconds') === 1
            ? ['nullable', 'integer', 'min:0']
            : ['required', 'integer', 'min:0'];
    }

    private function dynamicCancellationMinutesRules(): array
    {
        return $this->isDynamicEnabled()
            ? ['required', 'integer', 'min:0']
            : ['nullable', 'integer', 'min:0'];
    }

    private function additionalRequestsRules(): array
    {
        return ['nullable', 'array'];
    }

    private function additionalRequestsCountRules(): array
    {
        if (! $this->isAdditionalEnabled()) {
            return ['nullable', 'integer', 'min:0'];
        }

        return (int) $this->input('allow_unlimited_additional_requests') === 1
            ? ['nullable', 'integer', 'min:0']
            : ['required', 'integer', 'min:0'];
    }

    private function additionalDriverStopSecondsRules(): array
    {
        if (! $this->isAdditionalEnabled()) {
            return ['nullable', 'integer', 'min:0'];
        }

        return (int) $this->input('allow_unlimited_additional_driver_stop_seconds') === 1
            ? ['nullable', 'integer', 'min:0']
            : ['required', 'integer', 'min:0'];
    }

    private function additionalCancellationMinutesRules(): array
    {
        return $this->isAdditionalEnabled()
            ? ['required', 'integer', 'min:0']
            : ['nullable', 'integer', 'min:0'];
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('app.validation-error'),
            'statusCode' => 422,
        ], 422));
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $hasTenantId = filled($this->input('tenant_id'));
                $hasNewTenant = filled($this->input('new_tenant'));

                if (! $hasTenantId && ! $hasNewTenant) {
                    $validator->errors()->add('tenant_id', __('tenant::app.tenant-contracts.validation.tenant_required'));
                }

                if ($hasTenantId && $hasNewTenant) {
                    $validator->errors()->add('tenant_id', __('tenant::app.tenant-contracts.validation.tenant_exclusive'));
                }
            },

            function ($validator) {
                if (filled($this->input('supervisor_ids')) && filled($this->input('new_supervisors'))) {
                    $validator->errors()->add('supervisor_ids', __('tenant::app.tenant-contracts.validation.supervisor_exclusive'));
                }
            },

            function ($validator) {
                if (filled($this->input('new_tenant')) && filled($this->input('branches'))) {
                    $validator->errors()->add('branches', __('tenant::app.tenant-contracts.validation.branches_not_allowed_with_new_tenant'));

                    return;
                }

                $tenantId = $this->input('tenant_id');
                $branches = $this->input('branches');

                if (! $tenantId || empty($branches)) {
                    return;
                }

                $tenantBranchIds = TenantBranch::where('tenant_id', $tenantId)->pluck('id')->toArray();

                foreach ($branches as $branchId) {
                    if (! in_array($branchId, $tenantBranchIds)) {
                        $validator->errors()->add('branches', __('tenant::app.tenant-contracts.validation.branches_not_belong'));
                        break;
                    }
                }
            },

            function ($validator) {
                if ($this->start_date && $this->end_date && $this->start_date > $this->end_date) {
                    $validator->errors()->add('end_date', __('tenant::app.tenant-contracts.validation.end_date_invalid'));
                }
            },

            function ($validator) {
                $isDynamic = (int) $this->input('contract_type') === ContractTypeEnum::DYNAMIC_ROUTE->value;

                if ($isDynamic) {
                    if ((int) $this->input('allow_dynamic_requests') !== 1) {
                        $validator->errors()->add('allow_dynamic_requests', __('tenant::app.tenant-contracts.validation.dynamic_required_for_dynamic_route'));
                    }

                    if ((int) $this->input('allow_additional_requests') !== 1) {
                        $validator->errors()->add('allow_additional_requests', __('tenant::app.tenant-contracts.validation.additional_required_for_dynamic_route'));
                    }
                }
            },
        ];
    }
}
