<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use App\Types\CacheKeysType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\StateServiceInterface;
use Modules\Area\App\Http\Requests\Admin\State\StoreStateRequest;
use Modules\Area\App\Http\Requests\Admin\State\UpdateStateRequest;
use Modules\Area\App\resources\Admin\State\StateCollection;
use Modules\Area\App\resources\Admin\State\StateDropdownCollection;
use Modules\Area\App\resources\Admin\State\StateResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StateController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected StateServiceInterface $stateService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'code', 'countryId']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'country'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'country_id', 'code', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'country'];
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'countryId']);
            $data = $this->stateService->getAll(
                $filters,
                with: [],
                selected: ['id', 'country_id', 'code', 'is_active'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new StateDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByCountryId(int $countryId): JsonResponse
    {
        try {
            $data = $this->stateService->getByCountryId(
                $countryId,
                with: ['translations'],
                perPage: (int) request()->get('per_page', 10),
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

            $this->deleteCache(CacheKeysType::CITIES_CACHE);
            $this->deleteCache(CacheKeysType::statesCacheKey((int) $data['country_id']));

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
            $state = $this->stateService->findOneById($id);
            $this->stateService->updateOne($request->validated(), $id);

            $oldCountryId = (int) $state->country_id;
            $newCountryId = (int) $request->validated()['country_id'];

            $this->deleteCache(CacheKeysType::CITIES_CACHE);
            $this->deleteCache(CacheKeysType::statesCacheKey($oldCountryId));
            if ($newCountryId !== $oldCountryId) {
                $this->deleteCache(CacheKeysType::statesCacheKey($newCountryId));
            }

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $state = $this->stateService->findOneById($id);
            $this->stateService->deleteOne($id);
            $this->deleteCache(CacheKeysType::CITIES_CACHE);
            $this->deleteCache(CacheKeysType::statesCacheKey($state->country_id));

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $state = $this->stateService->findOneById($id);
            $this->stateService->toggleIsActive($id);
            $this->deleteCache(CacheKeysType::CITIES_CACHE);
            $this->deleteCache(CacheKeysType::statesCacheKey($state->country_id));

            return $this->messageResponse(
                __('area::app.states.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportStates(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }
}
