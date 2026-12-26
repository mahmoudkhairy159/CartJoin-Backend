<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Admin;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider\StoreShippingProviderRequest;
use Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider\UpdateShippingProviderRequest;
use Modules\ShippingProvider\App\resources\Admin\ShippingProvider\ShippingProviderCollection;
use Modules\ShippingProvider\App\resources\Admin\ShippingProvider\ShippingProviderResource;

class ShippingProviderController extends BaseController
{
    public function __construct(
        protected ShippingProviderServiceInterface $providerService,
    ) {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:shipping-providers.show')->only(['index', 'show']);
        $this->middleware('permission:shipping-providers.create')->only(['store']);
        $this->middleware('permission:shipping-providers.update')->only(['update']);
        $this->middleware('permission:shipping-providers.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingProviderServiceInterface
    {
        return $this->providerService;
    }

    protected function resourceClass(): string
    {
        return ShippingProviderResource::class;
    }

    protected function collectionClass(): string
    {
        return ShippingProviderCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'supportsLabels', 'supportsTracking', 'dateRange']);
    }

    /**
     * ShippingProvider is a global registry with no tenant() relation — override the
     * BaseController default (['tenant']) to avoid a RelationNotFoundException.
     */
    protected function indexWith(): array
    {
        return [];
    }

    protected function createdMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.deleted-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreShippingProviderRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $data = $this->providerService->adminDetail($id);

            return $this->successResponse(new ShippingProviderResource($data));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateShippingProviderRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    protected function handleNotFoundException(Exception $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        }

        return parent::handleNotFoundException($e);
    }
}
