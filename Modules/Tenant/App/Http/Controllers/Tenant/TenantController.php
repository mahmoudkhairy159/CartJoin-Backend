<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\Tenant\GetVehicleModelsByRouteTypeRequest;
use Modules\Tenant\App\Http\Requests\Tenant\Tenant\UpdateTenantRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantOwner\UpdateTenantOwnerRequest;
use Modules\Tenant\App\Http\Requests\Tenant\WorkingHours\UpdateWorkingHoursRequest;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Tenant\App\resources\Tenant\Tenant\TenantResource;
use Modules\Vehicle\App\Models\VehicleModel;
use Modules\Vehicle\App\resources\Tenant\VehicleModel\VehicleModelResource;

class TenantController extends Controller
{
    use ApiResponseTrait;

    protected $tenantService;

    protected $_config;

    protected $guard;

    protected $tenantId;

    /**
     * Constructor for TenantController
     *
     * @param  TenantServiceInterface  $tenantService  Service for handling tenant operations
     */
    public function __construct(TenantServiceInterface $tenantService)
    {
        $this->guard = 'tenant-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantService = $tenantService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:my-tenant-management.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:my-tenant-management.update'])->only(['update']);
        $this->middleware(['tenantPermission:my-tenant-management.update-working-hours'])->only(['updateWorkingHours']);
        $this->middleware(['tenantPermission:my-tenant-management.update-owners'])->only(['updateOwners']);

        $this->tenantId = Auth::guard('tenant-api')->user()?->tenant_id;
        request()->merge(['id' => $this->tenantId]);
    }

    /**
     * Show details of a specific tenant
     *
     * @param  string  $id  The ID of the tenant
     * @return \Illuminate\Http\JsonResponse Returns tenant resource
     *
     * @throws ModelNotFoundException When tenant not found
     * @throws \Exception When something else goes wrong
     */
    public function show()
    {
        try {
            $withCount = ['users'];
            $data = $this->tenantService->find($this->tenantId, $this->tenantRelationships(), [], $withCount);

            return $this->successResponse(new TenantResource($data));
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

    /**
     * Update a specific tenant
     *
     * @param  UpdateTenantRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateTenantRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->update($this->tenantId, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('tenant::app.tenant.tenants.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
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
     * Update the working hours of a tenant
     *
     * @param  UpdateWorkingHoursRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function updateWorkingHours(UpdateWorkingHoursRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->updateWorkingHours($this->tenantId, $data);
            if (! $updated) {
                return $this->errorResponse([], __('app.not-found'), 404);
            }

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    public function updateOwners(UpdateTenantOwnerRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantService->updateOwners($this->tenantId, $data);

            return $this->messageResponse(
                __('tenant::app.tenant.tenants.updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * Get vehicle models for a tenant based on contract and route type
     *
     * @param  GetVehicleModelsByRouteTypeRequest  $request  The validated request data
     * @param  string  $tenantId  The ID of the tenant
     * @return \Illuminate\Http\JsonResponse Returns collection of vehicle models
     *
     * @throws Exception When something goes wrong retrieving the vehicle models
     */
    public function getVehicleModelsByRouteType(GetVehicleModelsByRouteTypeRequest $request)
    {
        try {
            $validated = $request->validated();
            $contractId = (int) $validated['contract_id'];
            $ignoreContractVehicleRules = (int) $validated['ignore_contract_vehicle_rules'] === 1;

            if ($ignoreContractVehicleRules) {
                $filters = request()->except([
                    'contract_id',
                    'route_type',
                    'ignore_contract_vehicle_rules',
                ]);

                $vehicleModels = VehicleModel::query()
                    ->filter($filters)
                    ->with(['brand', 'country', 'images'])
                    ->orderBy('order')
                    ->get();

                return $this->successResponse(VehicleModelResource::collection($vehicleModels));
            }

            // contract_id ownership is already validated by the Form Request
            $contract = TenantContract::with('transportationContractVehicleTypes')
                ->findOrFail($contractId);

            $vehicleModelIds = $contract->transportationContractVehicleTypes
                ->pluck('vehicle_model_id')
                ->toArray();

            if (empty($vehicleModelIds)) {
                return $this->successResponse(VehicleModelResource::collection(collect([])));
            }

            $vehicleModels = VehicleModel::whereIn('id', $vehicleModelIds)
                ->with(['brand', 'country', 'images'])
                ->orderBy('order')
                ->get();

            return $this->successResponse(VehicleModelResource::collection($vehicleModels));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    private function tenantRelationships(): array
    {
        return [
            'owners',
            'workingDays',
            'dayOff',
        ];
    }
}
