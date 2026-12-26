<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\ListFlashSaleProductsRequest;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\StoreFlashSaleProductRequest;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\StoreFlashSaleProductsRequest;
use Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct\UpdateFlashSaleProductRequest;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\resources\Tenant\FlashSaleProduct\FlashSaleProductCollection;
use Modules\FlashSale\App\resources\Tenant\FlashSaleProduct\FlashSaleProductResource;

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
        $this->middleware('tenantPermission:flash-sales.update')->only(['store', 'bulk', 'update', 'destroy']);
    }

    public function index(ListFlashSaleProductsRequest $request, int $flashSaleId): JsonResponse
    {
        $products = $this->flashSaleProductService->getProductsByFlashSale(
            $flashSaleId,
            $request->filters(),
            with: ['variant.product.translations'],
            perPage: (int) $request->validated('per_page', 10),
        );

        return $this->successResponse(new FlashSaleProductCollection($products));
    }

    public function store(StoreFlashSaleProductRequest $request, int $flashSaleId): JsonResponse
    {
        $sale = $this->requireTenantOwnership($flashSaleId);
        $this->flashSaleProductService->addProduct($sale, $request->validated());

        return $this->messageResponse(__('flashsale::app.flash-sale-products.created-successfully'), true, 201);
    }

    public function bulk(StoreFlashSaleProductsRequest $request, int $flashSaleId): JsonResponse
    {
        $sale = $this->requireTenantOwnership($flashSaleId);
        $preview = (bool) $request->validated('preview', false);
        $rows = $this->flashSaleProductService->addProducts($sale, $request->validated('products'), $preview);

        return $this->successResponse(FlashSaleProductResource::collection($rows), statusCode: $preview ? 200 : 201);
    }

    public function update(UpdateFlashSaleProductRequest $request, int $flashSaleId, int $variantId): JsonResponse
    {
        $sale = $this->requireTenantOwnership($flashSaleId);
        $row = $this->flashSaleProductService->updateProduct($sale, $variantId, $request->validated());

        return $this->successResponse(new FlashSaleProductResource($row));
    }

    public function destroy(int $flashSaleId, int $variantId): JsonResponse
    {
        $sale = $this->requireTenantOwnership($flashSaleId);
        $this->flashSaleProductService->removeProduct($sale, $variantId);

        return $this->messageResponse(__('flashsale::app.flash-sale-products.deleted-successfully'), true, 200);
    }

    protected function requireTenantOwnership(int $flashSaleId): FlashSale
    {
        $sale = $this->flashSaleService->findOneById($flashSaleId);
        abort_unless((int) $sale->tenant_id === app(TenantContextInterface::class)->id(), 404);

        return $sale;
    }
}
