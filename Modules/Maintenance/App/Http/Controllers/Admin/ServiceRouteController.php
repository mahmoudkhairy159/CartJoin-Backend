<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\ServiceRouteInterface;
use Modules\Maintenance\App\resources\Admin\ServiceRoute\ServiceRouteCollection;
use Modules\Maintenance\App\resources\Admin\ServiceRoute\ServiceRouteResource;

class ServiceRouteController extends Controller
{
    use ApiResponseTrait;

    protected ServiceRouteInterface $serviceRouteService;

    protected string $guard = 'admin-api';

    public function __construct(ServiceRouteInterface $serviceRouteService)
    {
        $this->serviceRouteService = $serviceRouteService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:service_routes.show'])->only(['index', 'show']);
        $this->middleware(['permission:service_routes.export'])->only(['exportServiceRoutes']);
    }

    public function index(Request $request)
    {
        try {
            $filters = $request->all();
            $with = ['driver', 'driver.license', 'vehicle', 'destination'];
            $selected = [];
            $perPage = $request->integer('per_page', 15);
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');

            $routes = $this->serviceRouteService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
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
            $with = ['driver', 'driver.license', 'vehicle', 'destination'];

            $route = $this->serviceRouteService->find(
                $id,
                $with
            );
            if (! $route) {
                return $this->errorResponse([], __('app.not-found'), 404);
            }

            return $this->successResponse(new ServiceRouteResource($route));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function exportServiceRoutes(Request $request)
    {
        try {
            $result = $this->serviceRouteService->export(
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
                    $result['message'] ?? __('maintenance::app.service_routes.exported-successfully')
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
