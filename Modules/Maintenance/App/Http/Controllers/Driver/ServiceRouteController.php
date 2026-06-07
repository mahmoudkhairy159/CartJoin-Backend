<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\ServiceRouteInterface;
use Modules\Maintenance\App\Http\Requests\Driver\ServiceRoute\EndServiceRouteRequest;
use Modules\Maintenance\App\Http\Requests\Driver\ServiceRoute\StartServiceRouteRequest;
use Modules\Maintenance\App\resources\Driver\ServiceRoute\ServiceRouteCollection;
use Modules\Maintenance\App\resources\Driver\ServiceRoute\ServiceRouteResource;

class ServiceRouteController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'driver-api';

	protected ServiceRouteInterface $serviceRouteService;

	public function __construct(ServiceRouteInterface $serviceRouteService)
    {
		$this->serviceRouteService = $serviceRouteService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request)
    {
		try {
			$driver = Auth::user();
			$with = ['destination'];
			$perPage = $request->integer('per_page', 15);
			$sortBy = $request->get('sort_by', 'created_at');
			$sortDirection = $request->get('sort_direction', 'desc');

			$routes = $this->serviceRouteService->driverList(
				(int) $driver->id,
				$request->all(),
				$with,
				[],
				$sortBy,
				$sortDirection,
				$perPage
			);

			return $this->successResponse(new ServiceRouteCollection($routes));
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
			$driver = Auth::user();
			$route = $this->serviceRouteService->driverFind((int) $driver->id, $id, ['destination']);
			return $this->successResponse(new ServiceRouteResource($route));
		} catch (ModelNotFoundException $e) {
			return $this->errorResponse(
				[],
				__('maintenance::app.service_routes.not-found'),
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

    public function start(StartServiceRouteRequest $request)
    {
		try {
			$driver = Auth::user();
			$data = $request->validated();

			// Get vehicle_id from assigned vehicle
			if ($driver->vehicle) {
				$data['vehicle_id'] = $driver->vehicle->id;
			}

			$route = $this->serviceRouteService->start((int) $driver->id, $data);
			$route->load(['destination']);

			return $this->successResponse(
				new ServiceRouteResource($route),
				__('maintenance::app.service_routes.created-successfully'),
				201
			);
		} catch (\InvalidArgumentException $e) {
			return $this->errorResponse(
				[],
				$e->getMessage(),
				422
			);
		} catch (Exception $e) {
			return $this->errorResponse(
				[],
				__('maintenance::app.service_routes.created-failed'),
				500
			);
		}
    }

    public function end(EndServiceRouteRequest $request, int $id)
    {
		try {
			$driver = Auth::user();
			$route = $this->serviceRouteService->end((int) $driver->id, $id, $request->validated());
			$route->load(['destination']);

			return $this->successResponse(
				new ServiceRouteResource($route),
				__('maintenance::app.service_routes.ended-successfully'),
				200
			);
		} catch (ModelNotFoundException $e) {
			return $this->errorResponse(
				[],
				__('maintenance::app.service_routes.not-found'),
				404
			);
		} catch (\InvalidArgumentException $e) {
			return $this->errorResponse(
				[$e->getMessage()],
				__('maintenance::app.service_routes.ended-failed'),
				422
			);
		} catch (Exception $e) {
			return $this->errorResponse(
				[$e->getMessage()],
				__('maintenance::app.service_routes.ended-failed'),
				500
			);
		}
    }

    public function cancel(int $id)
    {
		try {
			$driver = Auth::user();
			$this->serviceRouteService->cancel((int) $driver->id, $id);

			return $this->messageResponse(
				__('maintenance::app.service_routes.cancelled-successfully'),
				true,
				200
			);
		} catch (ModelNotFoundException $e) {
			return $this->errorResponse(
				[],
				__('maintenance::app.service_routes.not-found'),
				404
			);
		} catch (\InvalidArgumentException $e) {
			return $this->errorResponse(
				[$e->getMessage()],
				__('maintenance::app.service_routes.cancelled-failed'),
				422
			);
		} catch (Exception $e) {
			return $this->errorResponse(
				[$e->getMessage()],
				__('maintenance::app.service_routes.cancelled-failed'),
				500
			);
		}
    }
}


