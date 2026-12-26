<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Http\Requests\User\ListStorefrontSalesRequest;
use Modules\FlashSale\App\Http\Requests\User\ShowStorefrontSaleRequest;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleCollection;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FlashSaleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FlashSaleStorefrontInterface $storefront,
    ) {}

    public function active(ListStorefrontSalesRequest $request): JsonResponse
    {
        return $this->listing($request, false);
    }

    public function upcoming(ListStorefrontSalesRequest $request): JsonResponse
    {
        return $this->listing($request, true);
    }

    public function show(ShowStorefrontSaleRequest $request, string $slug): JsonResponse
    {
        try {
            $sale = $this->storefront->detail(
                $request->storeId(),
                $slug,
                $request->currencyId(),
                (int) $request->validated('products_page', 1),
                $request->pageSize(),
            );
        } catch (ModelNotFoundException|NotFoundHttpException $error) {
            throw new NotFoundHttpException(previous: $error, headers: ['Cache-Control' => 'private, no-store']);
        }

        return $this->successResponse(new FlashSaleResource($sale))->header('Cache-Control', 'private, no-store');
    }

    private function listing(ListStorefrontSalesRequest $request, bool $upcoming): JsonResponse
    {
        $sales = $this->storefront->listing(
            $request->storeId(),
            $request->currencyId(),
            $upcoming,
            $request->pageSize(),
        );

        return $this->successResponse(new FlashSaleCollection($sales))->header('Cache-Control', 'private, no-store');
    }
}
