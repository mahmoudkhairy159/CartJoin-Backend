<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Contracts\TenantContractServiceInterface;
use Modules\Tenant\App\Enums\TripRequestTypeEnum;
use Modules\Vehicle\App\Contracts\VehicleServiceInterface;
use Modules\Vehicle\App\resources\Tenant\Vehicle\VehicleDropDownCollection;
use Modules\Vehicle\App\resources\Tenant\Vehicle\VehicleDropDownResource;

class VehicleController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VehicleServiceInterface $vehicleService,
        protected TenantContractServiceInterface $tenantContractService,
    ) {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    public function listDropdown()
    {
        try {
            $tenantId = (int) auth($this->guard)->user()->tenant_id;
            $with = ['vehicleBrand', 'vehicleModel'];
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $perPage = AdminDropdown::perPageFromConfig();

            $contractQueryKeys = [
                'contract_id',
                'type',
                'ignore_contract_vehicle_rules',
                'sort_by',
                'sort_direction',
                'page',
                'per_page',
            ];
            $filters = request()->except($contractQueryKeys);
            $filters['tenantId'] = $tenantId;

            if (request()->filled('contract_id')) {
                $validated = Validator::make(
                    request()->only(['contract_id', 'type', 'ignore_contract_vehicle_rules']),
                    [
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
                            'nullable',
                            'integer',
                            'in:0,1',
                        ],
                    ],
                    [
                        'contract_id.required' => __('vehicle::app.validation.contract_required'),
                        'contract_id.exists' => __('vehicle::app.validation.contract_not_found'),
                        'type.required' => __('vehicle::app.validation.invalid_type'),
                        'type.in' => __('vehicle::app.validation.invalid_type'),
                    ]
                )->validate();

                $ignoreContractVehicleRules = (int) ($validated['ignore_contract_vehicle_rules'] ?? 0) === 1;

                if ($ignoreContractVehicleRules) {
                    $data = $this->vehicleService->listForDropdown($filters, $with, $sortBy, $sortDirection, $perPage);
                } else {
                    $contractId = (int) $validated['contract_id'];
                    $vehicleTypesRelation = TripRequestTypeEnum::from((int) $validated['type'])
                        ->contractVehicleTypesRelation();

                    $contract = $this->tenantContractService->find($contractId, [
                        $vehicleTypesRelation,
                    ]);

                    if (! $contract || (int) $contract->tenant_id !== $tenantId) {
                        return $this->errorResponse([], __('tenant::app.tenant-contracts.not-found'), 404);
                    }

                    $vehicleTypeEntries = $contract->{$vehicleTypesRelation}->values();

                    if ($vehicleTypeEntries->isEmpty()) {
                        return $this->successResponse(VehicleDropDownResource::collection(collect()));
                    }

                    $data = $this->vehicleService->listForDropdownByContract(
                        $vehicleTypeEntries,
                        $filters,
                        $with,
                        $sortBy,
                        $sortDirection,
                        $perPage
                    );
                }
            } else {
                $data = $this->vehicleService->listForDropdown($filters, $with, $sortBy, $sortDirection, $perPage);
            }

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new VehicleDropDownCollection($data));
            }

            return $this->successResponse(VehicleDropDownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
