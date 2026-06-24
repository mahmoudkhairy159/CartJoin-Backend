<?php

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\ColorInterface;
use Modules\Core\App\Http\Requests\Admin\Color\StoreColorRequest;
use Modules\Core\App\Http\Requests\Admin\Color\UpdateColorRequest;
use Modules\Core\App\resources\Admin\Color\ColorDropdownCollection;
use Modules\Core\App\resources\Admin\Color\ColorDropdownResource;
use Modules\Core\App\resources\Admin\Color\ColorResource;

class ColorController extends Controller
{
    use ApiResponseTrait;

    protected $_config;

    protected $guard;

    public function __construct(protected ColorInterface $colorService)
    {
        $this->guard = 'admin-api';

        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:colors.show'])->only(['index', 'show']);
        $this->middleware(['permission:colors.create'])->only(['store']);
        $this->middleware(['permission:colors.update'])->only(['update']);
        $this->middleware(['permission:colors.destroy'])->only(['destroy']);
    }

    /**
     * Display a listing of the colors.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $filters = $request->all();
            $colors = $this->colorService->index($filters);

            return $this->successResponse(ColorResource::collection($colors));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown(Request $request)
    {
        try {
            $filters = $request->all();
            $colors = $this->colorService->index($filters);

            if ($colors instanceof LengthAwarePaginator) {
                return $this->successResponse(new ColorDropdownCollection($colors));
            }

            return $this->successResponse(ColorDropdownResource::collection($colors));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created color in storage.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreColorRequest $request)
    {
        try {
            $color = $this->colorService->store($request->validated());
            if (! $color) {
                return $this->messageResponse(
                    __('core::app.colors.created-failed'),
                    false,
                    400
                );
            }

            return $this->successResponse(
                new ColorResource($color),
                __('core::app.colors.created-successfully'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified color in storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateColorRequest $request, $id)
    {
        try {
            $updated = $this->colorService->update($id, $request->validated());
            if (! $updated) {
                return $this->messageResponse(
                    __('core::app.colors.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('core::app.colors.updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Remove the specified color from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->colorService->delete($id);
            if (! $deleted) {
                return $this->messageResponse(
                    __('core::app.colors.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('core::app.colors.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
