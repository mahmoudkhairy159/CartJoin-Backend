<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\MaintenanceRouteInterface;
use Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute\AcceptMaintenanceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute\RejectMaintenanceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute\StoreMaintenanceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute\UpdateMaintenanceRouteRequest;
use Modules\Maintenance\App\resources\Admin\MaintenanceRoute\MaintenanceRouteCollection;
use Modules\Maintenance\App\resources\Admin\MaintenanceRoute\MaintenanceRouteResource;

class MaintenanceRouteController extends Controller
{
    use ApiResponseTrait;

    protected MaintenanceRouteInterface $maintenanceRouteService;

    protected string $guard = 'admin-api';

    protected $_config;

    public function __construct(MaintenanceRouteInterface $maintenanceRouteService)
    {
        $this->maintenanceRouteService = $maintenanceRouteService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:maintenance_routes.show'])->only(['index', 'show']);
        $this->middleware(['permission:maintenance_routes.create'])->only(['store']);
        $this->middleware(['permission:maintenance_routes.update'])->only(['update']);
        $this->middleware(['permission:maintenance_routes.destroy'])->only(['destroy']);
        $this->middleware(['permission:maintenance_routes.accept'])->only(['accept']);
        $this->middleware(['permission:maintenance_routes.reject'])->only(['reject']);
        $this->middleware(['permission:maintenance_routes.export'])->only(['exportMaintenanceRoutes']);
    }

    public function index(Request $request)
    {
        try {
            $filters = $request->all();
            $filters['vehicleId'] = $filters['vehicleId'] ?? $filters['vehicle_id'] ?? null;
            $filters['serviceCenterId'] = $filters['serviceCenterId'] ?? $filters['service_center_id'] ?? null;
            $filters['driverId'] = $filters['driverId'] ?? $filters['driver_id'] ?? null;
            $filters['startedAt'] = $filters['startedAt'] ?? $filters['started_at'] ?? null;
            $filters['endedAt'] = $filters['endedAt'] ?? $filters['ended_at'] ?? null;

            $with = ['driver', 'driver.license', 'vehicle', 'serviceCenter'];
            $selected = [];
            $perPage = $request->integer('per_page', 15);
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');

            $routes = $this->maintenanceRouteService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new MaintenanceRouteCollection($routes));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id)
    {
        try {
            $with = ['driver', 'driver.license', 'vehicle', 'serviceCenter'];

            $route = $this->maintenanceRouteService->find(
                $id,
                $with
            );
            if (! $route) {
                return $this->errorResponse([], __('app.not-found'), 404);
            }

            return $this->successResponse(new MaintenanceRouteResource($route));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function store(StoreMaintenanceRouteRequest $request)
    {
        try {
            request()->merge(['reviewed_by' => Auth::guard('admin-api')->user()->id]);
            request()->merge(['reviewed_at' => now()]);
            $route = $this->maintenanceRouteService->store($request->all());
            $route->load(['driver', 'driver.license', 'vehicle', 'serviceCenter']);

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.stored-successfully'),
                201
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.stored-failed'),
                422
            );
        }
    }

    public function update(UpdateMaintenanceRouteRequest $request, int $id)
    {
        try {
            $route = $this->maintenanceRouteService->update($id, $request->validated());
            $route->load(['driver', 'driver.license', 'vehicle', 'serviceCenter']);

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.updated-successfully')
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.updated-failed'),
                422
            );
        }
    }

    public function destroy(int $id)
    {
        try {
            $this->maintenanceRouteService->destroy($id);

            return $this->messageResponse(
                __('maintenance::app.maintenance_routes.deleted-successfully'),
                true,
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.deleted-failed'),
                422
            );
        }
    }

    public function accept(AcceptMaintenanceRouteRequest $request, int $id)
    {
        try {
            $admin = Auth::guard('admin-api')->user();
            $maintenanceRoute = $this->maintenanceRouteService->accept($id, $request->validated());

            return $this->successResponse(
                new MaintenanceRouteResource($maintenanceRoute->fresh()),
                __('maintenance::app.maintenance_routes.accepted-successfully')
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.accepted-failed'),
                422
            );
        }
    }

    public function reject(RejectMaintenanceRouteRequest $request, int $id)
    {
        try {
            $route = $this->maintenanceRouteService->reject($id, $request->validated());

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.rejected-successfully')
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.rejected-failed'),
                422
            );
        }
    }

    public function exportMaintenanceRoutes(Request $request)
    {
        try {
            $result = $this->maintenanceRouteService->export(
                $request->all(),
                1000
            );

            if (is_array($result)) {
                if (isset($result['success']) && ! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'] ?? [],
                    $result['message'] ?? __('maintenance::app.maintenance_routes.exported-successfully')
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
}
