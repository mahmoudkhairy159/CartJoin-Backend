<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\Http\Requests\Admin\Color\StoreColorRequest;
use Modules\Core\App\Http\Requests\Admin\Color\UpdateColorRequest;
use Modules\Core\App\resources\Admin\Color\ColorCollection;
use Modules\Core\App\resources\Admin\Color\ColorDropdownCollection;
use Modules\Core\App\resources\Admin\Color\ColorDropdownResource;
use Modules\Core\App\resources\Admin\Color\ColorResource;

class ColorController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ColorServiceInterface $colorService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:colors.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:colors.create'])->only(['store']);
        $this->middleware(['permission:colors.update'])->only(['update']);
        $this->middleware(['permission:colors.destroy'])->only(['destroy']);
    }

    protected function getService(): ColorServiceInterface
    {
        return $this->colorService;
    }

    protected function resourceClass(): string
    {
        return ColorResource::class;
    }

    protected function collectionClass(): string
    {
        return ColorCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'title', 'code'];

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    protected function createdMessage(): string
    {
        return __('core::app.colors.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('core::app.colors.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('core::app.colors.deleted-successfully');
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(AdminResourceIndexRequest $request): JsonResponse
    {
        try {
            $filters = $request->safe()->only(['search', 'title', 'code']);
            $data = $this->colorService->getAll($filters, with: ['translations'], perPage: ApiPagination::limit($request->validated('per_page'), 10));

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new ColorDropdownCollection($data));
            }

            return $this->successResponse(ColorDropdownResource::collection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreColorRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateColorRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
