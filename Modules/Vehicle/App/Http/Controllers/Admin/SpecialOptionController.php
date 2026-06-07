<?php

namespace Modules\Vehicle\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\SpecialOptionServiceInterface;
use Modules\Vehicle\App\Http\Requests\Admin\SpecialOption\SpecialOptionReorderRequest;
use Modules\Vehicle\App\Http\Requests\Admin\SpecialOption\StoreSpecialOptionRequest;
use Modules\Vehicle\App\Http\Requests\Admin\SpecialOption\UpdateSpecialOptionRequest;
use Modules\Vehicle\App\resources\Admin\SpecialOption\SpecialOptionDropdownCollection;
use Modules\Vehicle\App\resources\Admin\SpecialOption\SpecialOptionDropdownResource;
use Modules\Vehicle\App\resources\Admin\SpecialOption\SpecialOptionResource;

class SpecialOptionController extends Controller
{
    use ApiResponseTrait;

    protected $specialOptionService;

    protected $_config;

    protected $guard;

    protected $with = ['createdBy', 'updatedBy', 'translations'];

    /**
     * Constructor for SpecialOptionController
     *
     * @param  SpecialOptionServiceInterface  $specialOptionService  Service for handling special option operations
     */
    public function __construct(SpecialOptionServiceInterface $specialOptionService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->specialOptionService = $specialOptionService;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:special-options.show'])->only(['index', 'show']);
        $this->middleware(['permission:special-options.create'])->only(['store']);
        $this->middleware(['permission:special-options.update'])->only(['update', 'show']);
        $this->middleware(['permission:special-options.destroy'])->only(['destroy']);
        $this->middleware(['permission:special-options.reorder'])->only(['reorder']);
    }

    /**
     * Display a listing of special options
     *
     * @return \Illuminate\Http\JsonResponse Returns collection of special options
     *
     * @throws \Exception When something goes wrong retrieving the options
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $data = $this->specialOptionService->list($filters, $this->with, [], 'order', 'asc');

            return $this->successResponse(SpecialOptionResource::collection($data));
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
            $filters = request()->all();
            $selected = ['id', 'image'];
            $data = $this->specialOptionService->listForDropdown($filters, [], $selected, 'order', 'asc', [], null);

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new SpecialOptionDropdownCollection($data));
            }

            return $this->successResponse(SpecialOptionDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created special option
     *
     * @param  StoreSpecialOptionRequest  $request  The validated request data
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When creation fails
     */
    public function store(StoreSpecialOptionRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->specialOptionService->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('vehicle::app.special_options.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.special_options.created-successfully'),
                true,
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific special option
     *
     * @param  string  $id  The ID of the special option
     * @return \Illuminate\Http\JsonResponse Returns special option resource
     *
     * @throws ModelNotFoundException When option not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $data = $this->specialOptionService->find($id, $this->with);

            return $this->successResponse(new SpecialOptionResource($data));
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
     * Update a specific special option
     *
     * @param  UpdateSpecialOptionRequest  $request  The validated request data
     * @param  string  $id  The ID of the special option to update
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When update fails
     */
    public function update(UpdateSpecialOptionRequest $request, $id)
    {
        try {
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->specialOptionService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('vehicle::app.special_options.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.special_options.updated-successfully'),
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
     * Soft delete a specific special option
     *
     * @param  string  $id  The ID of the special option to delete
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When deletion fails
     */
    public function destroy($id)
    {
        try {
            $deleted = $this->specialOptionService->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('vehicle::app.special_options.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('vehicle::app.special_options.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Reorder special options
     *
     * @param  SpecialOptionReorderRequest  $request  Request containing ordered option IDs and positions
     * @return \Illuminate\Http\JsonResponse Returns success/error message
     *
     * @throws \Exception When reordering fails
     */
    public function reorder(SpecialOptionReorderRequest $request)
    {
        try {
            $options = $request->input('options', []);
            $this->specialOptionService->reorder($options);

            return $this->messageResponse(
                __('vehicle::app.special_options.reordered-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }
}
