<?php

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Http\Requests\Admin\Tags\StoreTagRequest;
use Modules\Core\App\Http\Requests\Admin\Tags\UpdateTagRequest;
use Modules\Core\App\Repositories\TagRepository;
use Modules\Core\App\resources\Admin\Tag\TagDropdownCollection;
use Modules\Core\App\resources\Admin\Tag\TagDropdownResource;
use Modules\Core\App\resources\Admin\Tag\TagResource;

class TagController extends Controller
{
    use ApiResponseTrait;

    protected $tagRepository;

    protected $_config;

    protected $guard;

    public function __construct(TagRepository $tagRepository)
    {

        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tagRepository = $tagRepository;
        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tags.show'])->only(['index', 'show']);
        $this->middleware(['permission:tags.create'])->only(['store']);
        $this->middleware(['permission:tags.update'])->only(['update']);
        $this->middleware(['permission:tags.destroy'])->only(['destroy']);
    }

    /**Introduction
    Issues
    Changelog
    FAQ

     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->tagRepository->filter(request()->all())->orderBy('id', 'desc')->get();

            return $this->successResponse(TagResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function listDropdown()
    {
        try {
            $data = $this->tagRepository->filter(request()->all())->orderBy('id', 'desc')->get();

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new TagDropdownCollection($data));
            }

            return $this->successResponse(TagDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTagRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->tagRepository->create($data);

            if (! $created) {
                return $this->messageResponse(
                    __('core::app.tags.created-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('core::app.tags.created-successfully'),
                true,
                201
            );
        } catch (Exception $e) {
            //    return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        try {
            $data = $this->tagRepository->find($id);

            return $this->successResponse(new TagResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTagRequest $request, $id)
    {
        try {
            $tag = $this->tagRepository->find($id);
            if (! $tag) {
                return abort(404);
            }

            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->tagRepository->update($data, $id);

            if (! $updated) {
                return $this->messageResponse(
                    __('core::app.tags.updated-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('core::app.tags.updated-successfully'),
                true,
                200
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
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $tag = $this->tagRepository->find($id);
            if (! $tag) {
                return abort(404);
            }
            $deleted = $this->tagRepository->delete($id);

            if (! $deleted) {
                return $this->messageResponse(
                    __('core::app.tags.deleted-failed'),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __('core::app.tags.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
