<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider\EnableShippingProviderRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider\ListAvailableShippingProvidersRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider\ListTenantShippingProvidersRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider\UpdateCredentialsRequest;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShippingProvider\UpdateVendorLabelPolicyRequest;
use Modules\ShippingProvider\App\resources\Tenant\ShippingProvider\TenantShippingProviderCollection;
use Modules\ShippingProvider\App\resources\Tenant\ShippingProvider\TenantShippingProviderResource;

class TenantShippingProviderController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShippingProviderServiceInterface $providerService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-providers.show')->only(['index']);
        $this->middleware('tenantPermission:shipping-providers.enable')->only(['available', 'enable', 'activate', 'deactivate']);
        $this->middleware('tenantPermission:shipping-providers.credentials')->only(['credentials']);
        $this->middleware('tenantPermission:shipping-providers.vendor-labels')->only(['vendorLabelPolicy']);
        $this->middleware('tenantPermission:shipping-providers.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingProviderServiceInterface
    {
        return $this->providerService;
    }

    protected function resourceClass(): string
    {
        return TenantShippingProviderResource::class;
    }

    protected function collectionClass(): string
    {
        return TenantShippingProviderCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'name',
            'status',
        ];
    }

    public function index(ListTenantShippingProvidersRequest $request): JsonResponse
    {
        $data = $this->providerService->listTenantProviders(
            (int) $this->resolvedTenantId(),
            $request->filters(),
        );

        return $this->successResponse(new TenantShippingProviderCollection($data));
    }

    public function available(ListAvailableShippingProvidersRequest $request): JsonResponse
    {
        $providers = $this->providerService->availableForTenant(
            (int) $this->resolvedTenantId(),
            $request->searchTerm(),
            $request->perPage(),
        );

        return $this->successResponse([
            'data' => $providers->items(),
            'pagination' => [
                'total' => $providers->total(),
                'per_page' => $providers->perPage(),
                'current_page' => $providers->currentPage(),
                'last_page' => $providers->lastPage(),
                'from' => $providers->firstItem(),
                'to' => $providers->lastItem(),
            ],
        ]);
    }

    public function enable(EnableShippingProviderRequest $request, int $providerId): JsonResponse
    {
        try {
            $binding = $this->providerService->enableForTenant(
                (int) $this->resolvedTenantId(),
                $providerId,
                $request->boolean('is_active', true),
            );

            return $this->successResponse(
                new TenantShippingProviderResource($binding),
                __('shippingprovider::app.tenant.shipping_providers.created-successfully'),
                201,
            );
        } catch (ValidationException $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        } catch (ModelNotFoundException) {
            $message = __('basemodule::app.not-found');

            return $this->errorResponse([$message], $message, 404);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function credentials(UpdateCredentialsRequest $request, int $providerId): JsonResponse
    {
        try {
            $this->providerService->updateCredentials(
                (int) $this->resolvedTenantId(),
                $providerId,
                $request->validated()['credentials'],
            );

            return $this->messageResponse(
                __('shippingprovider::app.tenant.shipping_providers.credentials-updated'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->bindingFailure($e);
        }
    }

    public function vendorLabelPolicy(
        UpdateVendorLabelPolicyRequest $request,
        int $providerId,
    ): JsonResponse {
        try {
            $this->providerService->updateVendorLabelPolicy((int) $this->resolvedTenantId(), $providerId, $request->boolean('enabled'));

            return $this->messageResponse(__('shippingprovider::app.vendor-label-policy-updated'), true, 200);
        } catch (\Exception $e) {
            return $this->bindingFailure($e);
        }
    }

    public function activate(int $providerId): JsonResponse
    {
        try {
            $this->providerService->toggleActive((int) $this->resolvedTenantId(), $providerId, true);

            return $this->messageResponse(
                __('shippingprovider::app.tenant.shipping_providers.activated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->bindingFailure($e);
        }
    }

    public function deactivate(int $providerId): JsonResponse
    {
        try {
            $this->providerService->toggleActive((int) $this->resolvedTenantId(), $providerId, false);

            return $this->messageResponse(
                __('shippingprovider::app.tenant.shipping_providers.deactivated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->bindingFailure($e);
        }
    }

    public function destroy(int $providerId): JsonResponse
    {
        try {
            $this->providerService->detachFromTenant((int) $this->resolvedTenantId(), $providerId);

            return $this->messageResponse(
                __('shippingprovider::app.tenant.shipping_providers.detached-successfully'),
                true,
                200,
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->bindingFailure($e);
        }
    }

    private function bindingFailure(\Exception $e): JsonResponse
    {
        if ($e instanceof ModelNotFoundException) {
            $message = __('shippingprovider::app.tenant.shipping_providers.not-enabled');

            return $this->errorResponse([$message], $message, 404);
        }

        return $this->internalServerErrorResponse($e);
    }
}
