<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\Http\Requests\Admin\Tags\StoreTagRequest;
use Modules\Core\App\Http\Requests\Admin\Tags\UpdateTagRequest;
use Modules\Core\App\resources\Admin\Tag\TagCollection;
use Modules\Core\App\resources\Admin\Tag\TagDropdownCollection;
use Modules\Core\App\resources\Admin\Tag\TagDropdownResource;
use Modules\Core\App\resources\Admin\Tag\TagResource;

class TagController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected TagServiceInterface $tagService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:tags.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:tags.create'])->only(['store']);
        $this->middleware(['permission:tags.update'])->only(['update']);
        $this->middleware(['permission:tags.destroy'])->only(['destroy']);
    }

    protected function getService(): TagServiceInterface
    {
        return $this->tagService;
    }

    protected function resourceClass(): string
    {
        return TagResource::class;
    }

    protected function collectionClass(): string
    {
        return TagCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'isActive'];

    protected function indexWith(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return [];
    }

    protected function createdMessage(): string
    {
        return __('core::app.tags.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('core::app.tags.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('core::app.tags.deleted-successfully');
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(AdminResourceIndexRequest $request): JsonResponse
    {
        try {
            $filters = $request->safe()->only(['search', 'isActive']);
            $data = $this->tagService->getAll($filters, perPage: ApiPagination::limit($request->validated('per_page'), 10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new TagDropdownCollection($data));
            }

            return $this->successResponse(TagDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreTagRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateTagRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
