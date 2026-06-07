<?php

namespace Modules\Vehicle\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Contracts\TenantContractServiceInterface;
use Modules\Tenant\App\Enums\TripRequestTypeEnum;
use Modules\Vehicle\App\Contracts\VehicleServiceInterface;
use Modules\Vehicle\App\Http\Requests\Admin\Vehicle\GetVehiclesByContractRequest;
use Modules\Vehicle\App\Http\Requests\Admin\Vehicle\ImportVehiclesRequest;
use Modules\Vehicle\App\Http\Requests\Admin\Vehicle\StoreVehicleRequest;
use Modules\Vehicle\App\Http\Requests\Admin\Vehicle\UpdateVehicleRequest;
use Modules\Vehicle\App\resources\Admin\Vehicle\VehicleCollection;
use Modules\Vehicle\App\resources\Admin\Vehicle\VehicleDetailedResource;
use Modules\Vehicle\App\resources\Admin\Vehicle\VehicleDropDownCollection;
use Modules\Vehicle\App\resources\Admin\Vehicle\VehicleDropDownResource;
use Modules\Vehicle\App\resources\Admin\Vehicle\VehicleResource;

class VehicleController extends Controller
{
    use ApiResponseTrait;

    protected VehicleServiceInterface $vehicleService;

    protected TenantContractServiceInterface $tenantContractService;

    protected $_config;

    protected $guard;

    public function __construct(VehicleServiceInterface $vehicleService, TenantContractServiceInterface $tenantContractService)
    {
        $this->tenantContractService = $tenantContractService;
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleService = $vehicleService;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vehicles.show'])->only(['index', 'show']);
        $this->middleware(['permission:vehicles.create'])->only(['store', 'importVehicles', 'validateImportVehicles']);
        $this->middleware(['permission:vehicles.update'])->only(['update', 'show', 'toggleStatus']);
        $this->middleware(['permission:vehicles.destroy'])->only(['destroy']);
        $this->middleware(['permission:vehicles.reorder'])->only(['reorder']);
        $this->middleware(['permission:vehicles.export'])->only(['exportVehicles']);
    }

    public function index()
    {
        $sortBy = request()->get('sort_by', 'created_at');
        $sortDirection = request()->get('sort_direction', 'desc');
        $filters = request()->all();

        $with = ['vehicleBrand', 'lastMaintenanceRoute', 'driver', 'vehicleModel', 'vehicleModelType', 'country', 'createdBy', 'updatedBy', 'specialOptions'];
        try {
            $data = $this->vehicleService->list($filters, $with, $sortBy, $sortDirection);

            return $this->successResponse(new VehicleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Import vehicles from Excel/CSV. Queues job; no base_image in file.
     */
    public function importVehicles(ImportVehiclesRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $createdBy = auth()->guard($this->guard)->id();
            $result = $this->vehicleService->importVehicles($file, $chunkSize, $createdBy, $request->getOverride());

            return $this->successResponse($result, 202);
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        } catch (\RuntimeException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 500);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Validate vehicle import file without persisting (dry-run).
     */
    public function validateImportVehicles(ImportVehiclesRequest $request)
    {
        try {
            $file = $request->getFile();
            $chunkSize = $request->getChunkSize();
            $createdBy = auth()->guard($this->guard)->id();
            $result = $this->vehicleService->validateImportVehicles($file, $chunkSize, $createdBy, $request->getOverride());

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
            );
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    public function store(StoreVehicleRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();

            $created = $this->vehicleService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('vehicle::app.vehicles.created-failed'),
                    false,
                    400
                );
            }

            return $this->successResponse(
                new VehicleResource($created),
                __('vehicle::app.vehicles.created-successfully'),
                201
            );
        } catch (Exception $e) {

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function show($id)
    {
        try {
            $with = ['vehicleBrand', 'lastMaintenanceRoute', 'driver', 'vehicleModel', 'vehicleModelType', 'country', 'createdBy', 'updatedBy', 'specialOptions'];

            $data = $this->vehicleService->find($id, $with);

            return $this->successResponse(new VehicleDetailedResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateVehicleRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->vehicleService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('vehicle::app.vehicles.updated-failed'),
                    false,
                    400
                );
            }

            return $this->successResponse(
                new VehicleDetailedResource($updated),
                __('vehicle::app.vehicles.updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function destroy($id)
    {
        try {
            $deleted = $this->vehicleService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('vehicle::app.vehicles.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicles.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export vehicles to Excel file and download directly.
     */
    public function exportVehicles()
    {
        try {
            $result = $this->vehicleService->exportVehicles(
                request()->all(),
                1000
            );

            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'],
                    $result['message']
                );
            }

            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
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

            if (request()->filled('contract_id')) {
                $validated = $this->validate(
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
                );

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

                    if (! $contract) {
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

    /**
     * Return paginated vehicles whose model and year fall within the contract's
     * allowed vehicle types for the given trip type.
     *
     * Query **`type`**: {@see \Modules\Tenant\App\Enums\TripRequestTypeEnum} — **1** route/transportation,
     * **2** dynamic, **3** special.
     * Query **`ignore_contract_vehicle_rules`**: **1** returns vehicles without contract vehicle type constraints.
     * All standard VehicleFilter query parameters are also applied.
     */
    public function getByContract(GetVehiclesByContractRequest $request)
    {
        try {
            $validated = $request->validated();
            $contractId = (int) $validated['contract_id'];
            $ignoreContractVehicleRules = (int) $validated['ignore_contract_vehicle_rules'] === 1;

            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $filters = request()->except([
                'contract_id',
                'type',
                'ignore_contract_vehicle_rules',
                'sort_by',
                'sort_direction',
            ]);

            $with = ['vehicleBrand', 'lastMaintenanceRoute', 'driver', 'vehicleModel', 'vehicleModelType', 'country', 'createdBy', 'updatedBy', 'specialOptions'];

            if ($ignoreContractVehicleRules) {
                $data = $this->vehicleService->list($filters, $with, $sortBy, $sortDirection);

                return $this->successResponse(new VehicleCollection($data));
            }

            $vehicleTypesRelation = TripRequestTypeEnum::from((int) $validated['type'])
                ->contractVehicleTypesRelation();

            $contract = $this->tenantContractService->find($contractId, [
                $vehicleTypesRelation,
            ]);

            if (! $contract) {
                return $this->errorResponse([], __('tenant::app.tenant-contracts.not-found'), 404);
            }

            $vehicleTypeEntries = $contract->{$vehicleTypesRelation}->values();

            if ($vehicleTypeEntries->isEmpty()) {
                return $this->successResponse([]);
            }

            $data = $this->vehicleService->listByContract($vehicleTypeEntries, $filters, $with, $sortBy, $sortDirection);

            return $this->successResponse(new VehicleCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Toggle vehicle status between ACTIVE and INACTIVE
     *
     * @param  string  $id  The ID of the vehicle
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws ModelNotFoundException When vehicle not found
     * @throws \Exception When something else goes wrong
     */
    public function toggleStatus($id)
    {
        try {
            $result = $this->vehicleService->toggleStatus((int) $id);

            if (! $result) {
                return $this->messageResponse(
                    __('vehicle::app.vehicles.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.vehicles.updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
