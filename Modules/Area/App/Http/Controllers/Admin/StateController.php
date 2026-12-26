<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\StateServiceInterface;
use Modules\Area\App\Http\Requests\Admin\ExportStatesRequest;
use Modules\Area\App\Http\Requests\Admin\State\StoreStateRequest;
use Modules\Area\App\Http\Requests\Admin\State\UpdateStateRequest;
use Modules\Area\App\Http\Requests\GeoPageRequest;
use Modules\Area\App\resources\Admin\State\StateCollection;
use Modules\Area\App\resources\Admin\State\StateDropdownCollection;
use Modules\Area\App\resources\Admin\State\StateResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StateController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected StateServiceInterface $stateService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:states.show'])->only(['index', 'show', 'listDropdown', 'getByCountryId']);
        $this->middleware(['permission:states.create'])->only(['store']);
        $this->middleware(['permission:states.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:states.destroy'])->only(['destroy']);
        $this->middleware(['permission:states.export'])->only(['exportStates']);
    }

    protected function getService(): StateServiceInterface
    {
        return $this->stateService;
    }

    protected function resourceClass(): string
    {
        return StateResource::class;
    }

    protected function collectionClass(): string
    {
        return StateCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'countryId'];

    protected function indexWith(): array
    {
        return ['translations', 'country.translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'country_id', 'code', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'country.translations'];
    }

    protected function createdMessage(): string
    {
        return __('area::app.states.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('area::app.states.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('area::app.states.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.states.not-found');
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(AdminResourceIndexRequest $request): JsonResponse
    {
        try {
            $filters = $request->safe()->only(['search', 'isActive', 'countryId']);
            $data = $this->stateService->getAll(
                $filters,
                with: ['translations:id,state_id,locale,name'],
                selected: ['id', 'country_id', 'code', 'is_active'],
                perPage: ApiPagination::limit($request->validated('per_page'), 10),
            );

            return $this->successResponse(new StateDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByCountryId(GeoPageRequest $request, int $countryId): JsonResponse
    {
        try {
            $data = $this->stateService->getByCountryId(
                $countryId,
                with: ['translations'],
                perPage: $request->perPage(10),
            );

            return $this->successResponse(new StateCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreStateRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $this->stateService->createOne($data);

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateStateRequest $request, int $id): JsonResponse
    {
        try {
            $this->stateService->findOneById($id);
            $this->stateService->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->stateService->findOneById($id);
            $this->stateService->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->stateService->findOneById($id);
            $this->stateService->toggleIsActive($id);

            return $this->messageResponse(
                __('area::app.states.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportStates(ExportStatesRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
