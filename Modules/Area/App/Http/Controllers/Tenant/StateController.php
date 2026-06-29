<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\StateServiceInterface;
use Modules\Area\App\resources\Tenant\State\StateCollection;
use Modules\Area\App\resources\Tenant\State\StateResource;

class StateController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected StateServiceInterface $stateService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = ['isActive' => 1];
            if ($request->filled('country_id')) {
                $filters['countryId'] = $request->get('country_id');
            }

            $data = $this->stateService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'country_id', 'code', 'is_active'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new StateCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function getByCountryId(int $countryId): JsonResponse
    {
        try {
            $data = $this->stateService->getByCountryId(
                $countryId,
                filters: ['isActive' => 1],
                with: ['translations'],
                perPage: (int) request()->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new StateCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $state = $this->stateService->findOneById($id, with: ['translations']);

            return $this->successResponse(new StateResource($state));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('area::app.states.not-found'), 404);
        }
    }
}
