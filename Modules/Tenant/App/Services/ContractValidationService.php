<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Contracts\Validation\Validator;
use Modules\Tenant\App\Enums\ContractVehicleTypeSectionEnum;
use Modules\Tenant\App\Models\TenantContract;
use Modules\TenantRoute\App\Models\TenantRoute;

class ContractValidationService
{
    public function isActive(?TenantContract $contract, mixed $date = null): bool
    {
        if (! $contract) {
            return false;
        }

        try {
            return $contract->isActiveForDate($date ?? now());
        } catch (\Throwable) {
            return false;
        }
    }

    public function validateOwnership(
        Validator $validator,
        ?TenantContract $contract,
        ?int $tenantId,
        string $field = 'tenant_contract_id'
    ): bool {
        if (! $contract || ! $tenantId) {
            return true;
        }

        if ((int) $contract->tenant_id !== (int) $tenantId) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.contract_not_found'));

            return false;
        }

        return true;
    }

    public function validateActivity(
        Validator $validator,
        ?TenantContract $contract,
        string $field = 'tenant_contract_id',
        mixed $date = null
    ): bool {
        if (! $contract) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.contract_not_found'));

            return false;
        }

        if (! $this->isActive($contract, $date)) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.inactive_contract'));

            return false;
        }

        return true;
    }

    public function validateRouteLimit(Validator $validator, TenantContract $contract, ?int $exceptRouteId = null, string $field = 'tenant_contract_id'): bool
    {
        $existingRoutesCount = TenantRoute::query()
            ->where('tenant_contract_id', $contract->id)
            ->when($exceptRouteId, fn ($query) => $query->where('id', '!=', $exceptRouteId))
            ->count();

        if ($contract->number_of_routes !== null && $existingRoutesCount >= (int) $contract->number_of_routes) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.route_limit_exceeded'));

            return false;
        }

        return true;
    }

    public function validateBranch(
        Validator $validator,
        TenantContract $contract,
        ?int $tenantBranchId,
        string $field = 'tenant_branch_id'
    ): bool {
        if (! $tenantBranchId) {
            return true;
        }

        $belongsToContract = $contract->branches()
            ->where('tenant_branches.id', $tenantBranchId)
            ->exists();

        if (! $belongsToContract) {
            $validator->errors()->add($field, __('tenant::app.tenant_contract.validation.branch_not_allowed'));

            return false;
        }

        return true;
    }

    public function validateVehicleType(
        Validator $validator,
        TenantContract $contract,
        ?int $vehicleModelId,
        ContractVehicleTypeSectionEnum $section,
        ?int $yearFrom = null,
        ?int $yearTo = null,
        string $field = 'vehicle_model_id',
        string $yearFromField = 'vehicle_year_from',
        string $yearToField = 'vehicle_year_to',
        ?string $vehicleNotAllowedMessage = null
    ): bool {
        if (! $vehicleModelId) {
            return true;
        }

        // Step 1 — confirm the vehicle model is listed under the contract section.
        $sectionQuery = match ($section) {
            ContractVehicleTypeSectionEnum::TRANSPORTATION => $contract->transportationContractVehicleTypes(),
            ContractVehicleTypeSectionEnum::SPECIAL => $contract->specialContractVehicleTypes(),
            ContractVehicleTypeSectionEnum::DYNAMIC => $contract->dynamicContractVehicleTypes(),
        };

        $contractVehicleTypes = $sectionQuery
            ->where('vehicle_model_id', $vehicleModelId)
            ->get();
        if ($contractVehicleTypes->isEmpty()) {
            $validator->errors()->add(
                $field,
                $vehicleNotAllowedMessage ?? __('tenant::app.tenant_contract.validation.vehicle_not_allowed')
            );

            return false;
        }

        if ($yearFrom !== null || $yearTo !== null) {
            $matches = $contractVehicleTypes->contains(
                fn (object $entry): bool => self::contractEntryAcceptsVehicleYears($entry, $yearFrom, $yearTo)
            );

            if (! $matches) {
                $message = __('tenant::app.tenant_contract.validation.vehicle_year_out_of_range');
                $validator->errors()->add($yearFromField, $message);
                $validator->errors()->add($yearToField, $message);

                return false;
            }
        }

        return true;
    }

    /**
     * @param  object{year_from: int|null, year_to: int|null}  $entry
     */
    private static function contractEntryAcceptsVehicleYears(object $entry, ?int $yearFrom, ?int $yearTo): bool
    {
        $vehicleLo = $yearFrom ?? $yearTo;
        $vehicleHi = $yearTo ?? $yearFrom;

        if ($vehicleLo === null && $vehicleHi === null) {
            return true;
        }

        $lo = (int) min((int) $vehicleLo, (int) $vehicleHi);
        $hi = (int) max((int) $vehicleLo, (int) $vehicleHi);

        $allowedFrom = $entry->year_from;
        $allowedTo = $entry->year_to;

        if ($allowedFrom !== null && $lo < (int) $allowedFrom) {
            return false;
        }

        if ($allowedTo !== null && $hi > (int) $allowedTo) {
            return false;
        }

        return true;
    }
}
