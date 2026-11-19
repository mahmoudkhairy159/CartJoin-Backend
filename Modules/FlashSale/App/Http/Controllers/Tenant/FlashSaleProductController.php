<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\StoreFlashSaleProductRequest;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\resources\Tenant\FlashSaleProduct\FlashSaleProductCollection;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;

class FlashSaleProductController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected FlashSaleServiceInterface $flashSaleService,
        protected FlashSaleProductServiceInterface $flashSaleProductService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:flash-sales.show')->only(['index']);
        $this->middleware('tenantPermission:flash-sales.update')->only(['store', 'destroy']);
    }

    public function index(Request $request, int $flashSaleId): JsonResponse
    {
        try {
            $this->requireTenantOwnership($flashSaleId);

            $products = $this->flashSaleProductService->getProductsByFlashSale(
                $flashSaleId,
                $request->only(['search', 'variantId', 'isActive']),
                with: ['variant.product.translations'],
                perPage: (int) $request->get('per_page', 10),
            );

            return $this->successResponse(new FlashSaleProductCollection($products));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.not-found'), 404);
        }
    }

    public function store(StoreFlashSaleProductRequest $request, int $flashSaleId): JsonResponse
    {
        try {
            $flashSale = $this->requireTenantOwnership($flashSaleId);

            $this->flashSaleProductService->addProduct($flashSale, $request->validated());

            return $this->messageResponse(__('flashsale::app.flash-sale-products.created-successfully'), true, 201);
        } catch (FeatureUnavailableException $e) {
            throw $e;
        } catch (\Exception $e) {
            // Ownership violations throw a generic Exception with the
            // not-found message — return 404 (anti-enumeration). All
            // other errors (validation, duplicate, etc.) get 422.
            $message = $e->getMessage();
            $isNotFound = $message === __('basemodule::app.not-found')
                || $message === __('flashsale::app.flash-sale-products.variant-in-active-flash-sale');

            return $this->errorResponse(
                [$message],
                $message,
                $isNotFound ? 404 : 422,
            );
        }
    }

    public function destroy(int $flashSaleId, int $variantId): JsonResponse
    {
        try {
            $flashSale = $this->requireTenantOwnership($flashSaleId);

            $this->flashSaleProductService->removeProduct($flashSale, $variantId);

            return $this->messageResponse(__('flashsale::app.flash-sale-products.deleted-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.not-found'), 404);
        }
    }

    /**
     * Verify the flash sale belongs to the current tenant. Returns the
     * flash sale model so callers can pass it to the service without a
     * second query.
     *
     * @throws \Exception Always — on mismatch or not-found.
     */
    protected function requireTenantOwnership(int $flashSaleId): FlashSale
    {
        $flashSale = $this->flashSaleService->findOneById($flashSaleId);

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
}
