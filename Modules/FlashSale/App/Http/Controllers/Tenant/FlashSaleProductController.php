<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\StoreFlashSaleProductRequest;
use Modules\FlashSale\App\resources\Tenant\FlashSaleProduct\FlashSaleProductCollection;
use Illuminate\Http\Request;

class FlashSaleProductController extends Controller
{
    use ApiResponseTrait;

    protected ?int $tenantID;

    public function __construct(
        protected FlashSaleServiceInterface $flashSaleService,
        protected FlashSaleProductServiceInterface $flashSaleProductService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;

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
                $request->only(['variantId', 'isActive']),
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
            $flashSale = $this->flashSaleService->findOneById($flashSaleId);
            $this->requireTenantOwnership($flashSaleId);

            $this->flashSaleProductService->addProduct($flashSale, $request->validated());

            return $this->messageResponse(__('flashsale::app.flash-sale-products.created-successfully'), true, 201);
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        }
    }

    public function destroy(int $flashSaleId, int $variantId): JsonResponse
    {
        try {
            $flashSale = $this->flashSaleService->findOneById($flashSaleId);
            $this->requireTenantOwnership($flashSaleId);

            $this->flashSaleProductService->removeProduct($flashSale, $variantId);

            return $this->messageResponse(__('flashsale::app.flash-sale-products.deleted-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.not-found'), 404);
        }
    }

    protected function requireTenantOwnership(int $flashSaleId): void
    {
        $flashSale = $this->flashSaleService->findOneById($flashSaleId);

        if ((int) $flashSale->tenant_id !== (int) $this->tenantID) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }
}
