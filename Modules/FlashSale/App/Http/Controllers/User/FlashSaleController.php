<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleCollection;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleResource;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FlashSaleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FlashSaleStorefrontInterface $storefront,
        private readonly TenantContextInterface $tenant,
        private readonly StorefrontTenantResolver $resolver,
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
        try {
            $sale = $this->storefront->detail(
                $this->tenantId($request),
                $slug,
                $request->integer('currency_id'),
                max(1, $request->integer('products_page', 1)),
                max(1, min(50, $request->integer('products_per_page', 24))),
            );
        } catch (ModelNotFoundException|NotFoundHttpException $error) {
            throw new NotFoundHttpException(previous: $error, headers: ['Cache-Control' => 'private, no-store']);
        }

        return $this->successResponse(new FlashSaleResource($sale))->header('Cache-Control', 'private, no-store');
    }

    private function listing(Request $request, bool $upcoming): JsonResponse
    {
        $sales = $this->storefront->listing(
            $this->tenantId($request),
            $request->integer('currency_id'),
            $upcoming,
            max(1, min(30, $request->integer('per_page', 10))),
        );

        return $this->successResponse(new FlashSaleCollection($sales))->header('Cache-Control', 'private, no-store');
    }

    private function tenantId(Request $request): int
    {
        $id = $this->tenant->id() ?? $this->resolver->resolve($request);
        abort_if($id === null, 404);

        return $id;
    }
}
