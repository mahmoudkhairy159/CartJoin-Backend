<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\Tenant\App\Enums\ContractVehicleTypeSectionEnum;
use Modules\Tenant\App\Models\ContractAdditionalRequest;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Trip\App\Enums\TripRequestStatusEnum;
use Modules\Trip\App\Enums\TripRequestTypeEnum;
use Modules\Trip\App\Models\TripRequest;

class AdditionalRequestValidator
{
    public function canCreate(TenantContract $contract): bool
    {
        return $this->isEnabled($contract) && $this->hasQuota($contract);
    }

    public function isEnabled(TenantContract $contract): bool
    {
        return (int) $contract->allow_additional_requests === 1;
    }

    public function hasQuota(TenantContract $contract): bool
    {
        if ((int) $contract->allow_unlimited_additional_requests === 1) {
            return true;
        }

        $approvedSpecialCount = TripRequest::query()
            ->where('tenant_contract_id', $contract->id)
            ->where('type', TripRequestTypeEnum::SPECIAL_REQUEST->value)
            ->where('status', TripRequestStatusEnum::APPROVED->value)
            ->count();

        return $approvedSpecialCount < (int) $contract->additional_requests_count;
    }

    public function assertCanCreate(Validator $validator, TenantContract $contract, string $field = 'type'): bool
    {
        if (! $this->validateEnabled($validator, $contract, $field)) {
            return false;
        }

        return $this->validateQuota($validator, $contract, $field);
    }

    public function assertCanCancel(Validator $validator, TenantContract $contract, string $field = 'status'): bool
    {
        if ((int) $contract->allow_cancel_of_additional_requests !== 1) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.additional_cancellation_not_allowed'));

            return false;
        }

        return true;
    }

    public function assertWithinCancellationWindow(
        Validator $validator,
        TenantContract $contract,
        CarbonInterface $pickupAt,
        string $field = 'status'
    ): bool {
        return $this->validateCancellationWindow($validator, $contract, $pickupAt, $field);
    }

    public function validateVehicleForAdditionalRequest(
        Validator $validator,
        ContractAdditionalRequest $additionalRequest,
        ?int $vehicleModelId,
        ?int $yearFrom = null,
        ?int $yearTo = null,
        string $field = 'vehicle_model_id'
    ): bool {
        if (! $vehicleModelId) {
            return true;
        }

        $contract = $additionalRequest->tenantContract;

        return app(ContractValidationService::class)->validateVehicleType(
            $validator,
            $contract,
            $vehicleModelId,
            ContractVehicleTypeSectionEnum::SPECIAL,
            $yearFrom,
            $yearTo,
            $field,
            'vehicle_year_from',
            'vehicle_year_to',
            __('tenant::app.tenant_contract.validation.vehicle_not_allowed_for_additional_request')
        );
    }

    public function validateEnabled(Validator $validator, TenantContract $contract, string $field = 'type'): bool
    {
        if (! $this->isEnabled($contract)) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.additional_requests_not_allowed'));

            return false;
        }

        return true;
    }

    public function validateQuota(Validator $validator, TenantContract $contract, string $field = 'type'): bool
    {
        if (! $this->hasQuota($contract)) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.additional_requests_limit_exceeded'));

            return false;
        }

        return true;
    }

    public function validateCancellationWindow(
        Validator $validator,
        TenantContract $contract,
        CarbonInterface $pickupAt,
        string $field = 'status'
    ): bool {
        if ((int) $contract->additional_cancellation_minutes <= 0) {
            return true;
        }

        $minutesUntilPickup = now()->diffInMinutes($pickupAt, false);

        if ($minutesUntilPickup < (int) $contract->additional_cancellation_minutes) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.cancellation_window_exceeded'));

            return false;
        }

        return true;
    }
}
