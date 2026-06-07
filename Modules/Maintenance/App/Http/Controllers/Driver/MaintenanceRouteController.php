<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\MaintenanceRouteInterface;
use Modules\Maintenance\App\Http\Requests\Driver\MaintenanceRoute\EndMaintenanceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Driver\MaintenanceRoute\MaintenanceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Driver\MaintenanceRoute\StartMaintenanceRouteRequest;
use Modules\Maintenance\App\resources\Driver\MaintenanceRoute\MaintenanceRouteCollection;
use Modules\Maintenance\App\resources\Driver\MaintenanceRoute\MaintenanceRouteResource;

class MaintenanceRouteController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'driver-api';

    protected MaintenanceRouteInterface $maintenanceRouteService;

    public function __construct(MaintenanceRouteInterface $maintenanceRouteService)
    {
        $this->maintenanceRouteService = $maintenanceRouteService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $with = ['serviceCenter'];
            $perPage = $request->integer('per_page', 15);
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');

            $routes = $this->maintenanceRouteService->driverList(
                (int) $driver->id,
                $request->all(),
                $with,
                [],
                $sortBy,
                $sortDirection,
                $perPage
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
            $driver = Auth::guard('driver-api')->user();
            $route = $this->maintenanceRouteService->driverFind((int) $driver->id, $id, ['serviceCenter']);

            return $this->successResponse(new MaintenanceRouteResource($route));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function request(MaintenanceRouteRequest $request)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $data = $request->validated();

            // Get vehicle_id from assigned vehicle
            if ($driver->vehicle) {
                $data['vehicle_id'] = $driver->vehicle->id;
            }

            $route = $this->maintenanceRouteService->request((int) $driver->id, $data);

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.created-successfully'),
                201
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.created-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.created-failed'),
                500
            );
        }
    }

    public function start(StartMaintenanceRouteRequest $request, int $id)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $data = $request->validated();

            // Check if the driver owns this maintenance route before starting
            $routeOwner = $this->maintenanceRouteService->find($id);

            if (! $routeOwner || $routeOwner->driver_id !== $driver->id) {
                return $this->errorResponse(
                    [],
                    __('maintenance::app.maintenance_routes.not-found'),
                    404
                );
            }

            $route = $this->maintenanceRouteService->start((int) $driver->id, $id, $data);
            $route->load(['serviceCenter']);

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.created-successfully'),
                201
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.created-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.created-failed'),
                500
            );
        }
    }

    public function end(EndMaintenanceRouteRequest $request, int $id)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $data = $request->validated();
            $route = $this->maintenanceRouteService->end((int) $driver->id, $id, $data);

            return $this->successResponse(
                new MaintenanceRouteResource($route),
                __('maintenance::app.maintenance_routes.ended-successfully'),
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.ended-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.ended-failed'),
                500
            );
        }
    }

    public function cancel(int $id)
    {
        try {
            $driver = Auth::guard('driver-api')->user();
            $this->maintenanceRouteService->cancel((int) $driver->id, $id);

            return $this->messageResponse(
                __('maintenance::app.maintenance_routes.cancelled-successfully'),
                true,
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.maintenance_routes.not-found'),
                404
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.cancelled-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.maintenance_routes.cancelled-failed'),
                500
            );
        }
    }
}
