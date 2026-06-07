<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Trip\App\Enums\TripRequestStatusEnum;
use Modules\Trip\App\Enums\TripRequestTypeEnum;
use Modules\Trip\App\Models\TripRequest;

class DynamicRequestValidator
{
    public function canCreate(TenantContract $contract): bool
    {
        return $this->isEnabled($contract) && $this->hasQuota($contract);
    }

    public function isEnabled(TenantContract $contract): bool
    {
        return (int) $contract->allow_dynamic_requests === 1;
    }

    public function hasQuota(TenantContract $contract): bool
    {
        if ((int) $contract->allow_unlimited_dynamic_requests === 1) {
            return true;
        }

        $approvedDynamicCount = TripRequest::query()
            ->where('tenant_contract_id', $contract->id)
            ->where('type', TripRequestTypeEnum::DYNAMIC_REQUEST->value)
            ->where('status', TripRequestStatusEnum::APPROVED->value)
            ->count();

        return $approvedDynamicCount < (int) $contract->dynamic_requests_count;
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
        if ((int) $contract->allow_cancel_of_dynamic_requests !== 1) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.dynamic_cancellation_not_allowed'));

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
        if ((int) $contract->dynamic_cancellation_minutes <= 0) {
            return true;
        }

        $minutesUntilPickup = now()->diffInMinutes($pickupAt, false);

        if ($minutesUntilPickup < (int) $contract->dynamic_cancellation_minutes) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.dynamic_cancellation_window_exceeded'));

            return false;
        }

        return true;
    }

    public function validateEnabled(Validator $validator, TenantContract $contract, string $field = 'type'): bool
    {
        if (! $this->isEnabled($contract)) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.dynamic_requests_not_allowed'));

            return false;
        }

        return true;
    }

    public function validateQuota(Validator $validator, TenantContract $contract, string $field = 'type'): bool
    {
        if (! $this->hasQuota($contract)) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.dynamic_requests_limit_exceeded'));

            return false;
        }

        return true;
    }
}
