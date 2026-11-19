<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleCollection;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleResource;

class FlashSaleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FlashSaleStorefrontInterface $storefront,
        private readonly TenantContextInterface $tenant,
    ) {}

    public function active(Request $request): JsonResponse
    {
        return $this->listing($request, false);
    }

    public function upcoming(Request $request): JsonResponse
    {
        return $this->listing($request, true);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $sale = $this->storefront->detail(
            $this->tenantId(),
            $slug,
            $request->integer('currency_id'),
            max(1, $request->integer('products_page', 1)),
            max(1, min(50, $request->integer('products_per_page', 24))),
        );

        return $this->successResponse(new FlashSaleResource($sale));
    }

    private function listing(Request $request, bool $upcoming): JsonResponse
    {
        $sales = $this->storefront->listing(
            $this->tenantId(),
            $request->integer('currency_id'),
            $upcoming,
            max(1, min(30, $request->integer('per_page', 10))),
        );

        return $this->successResponse(new FlashSaleCollection($sales));
    }

    private function tenantId(): int
    {
        $id = $this->tenant->id();
        abort_if($id === null, 404);

        return $id;
    }
}
