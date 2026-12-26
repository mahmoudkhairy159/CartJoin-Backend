<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSale\StoreFlashSaleRequest;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSale\UpdateFlashSaleRequest;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\resources\Tenant\FlashSale\FlashSaleCollection;
use Modules\FlashSale\App\resources\Tenant\FlashSale\FlashSaleResource;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;

class FlashSaleController extends BaseController
{
    public function __construct(
        protected FlashSaleServiceInterface $flashSaleService
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:flash-sales.show')->only(['index', 'show', 'scheduleOptions']);
        $this->middleware('tenantPermission:flash-sales.create')->only(['store']);
        $this->middleware('tenantPermission:flash-sales.update')->only(['update']);
        $this->middleware('tenantPermission:flash-sales.destroy')->only(['destroy']);
        $this->middleware('tenantPermission:flash-sales.activate')->only(['activate']);
        $this->middleware('tenantPermission:flash-sales.end')->only(['end']);
        $this->middleware('tenantPermission:flash-sales.cancel')->only(['cancel']);
    }

    protected function getService(): FlashSaleServiceInterface
    {
        return $this->flashSaleService;
    }

    protected function resourceClass(): string
    {
        return FlashSaleResource::class;
    }

    protected function collectionClass(): string
    {
        return FlashSaleCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'status',
            'starts_at',
            'ends_at',
        ];
    }

    public const INDEX_FILTERS = ['search', 'status', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWithCount(): array
    {
        return ['products'];
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['products', 'translations'];
    }

    protected function createdMessage(): string
    {
        return __('flashsale::app.flash-sales.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('flashsale::app.flash-sales.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('flashsale::app.flash-sales.deleted-successfully');
    }

    protected function requireTenantOwnership(int $id): FlashSale
    {
        $flashSale = $this->flashSaleService->findOneById($id);

        if ((int) $flashSale->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $flashSale;
    }

    /**
     * Resolve the tenant id lazily inside action methods.
     *
     * Laravel builds the controller once (before the middleware pipeline runs)
     * to gather controller middleware, so the JWT guard may not yet be
     * resolved during __construct. Reading the tenant_id inside each action
     * avoids this fragility without changing behavior for a normal
     * authenticated request.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function scheduleOptions(): JsonResponse
    {
        return $this->successResponse(['timezone' => $this->flashSaleService->scheduleTimezone()]);
    }

    public function store(StoreFlashSaleRequest $request): JsonResponse
    {
        try {
            $sale = $this->flashSaleService->createOne($request->validated());

            return $this->successResponse(['id' => (int) $sale->getKey()], $this->createdMessage(), 201);
        } catch (FeatureUnavailableException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateFlashSaleRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function activate(int $id): JsonResponse
    {
        try {
            $flashSale = $this->requireTenantOwnership($id);
            $published = $this->flashSaleService->activate($flashSale);
            $message = $published->phase() === 'scheduled' ? 'scheduled-successfully' : 'activated-successfully';

            return $this->messageResponse(__('flashsale::app.flash-sales.'.$message), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function end(int $id): JsonResponse
    {
        try {
            $flashSale = $this->requireTenantOwnership($id);
            $this->flashSaleService->end($flashSale);

            return $this->messageResponse(__('flashsale::app.flash-sales.ended-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function cancel(int $id): JsonResponse
    {
        try {
            $flashSale = $this->requireTenantOwnership($id);
            $this->flashSaleService->cancel($flashSale);

            return $this->messageResponse(__('flashsale::app.flash-sales.cancelled-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
