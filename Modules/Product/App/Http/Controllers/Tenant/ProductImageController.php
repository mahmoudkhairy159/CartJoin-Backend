<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\ProductImage\ReorderProductImagesRequest;
use Modules\Product\App\Http\Requests\Tenant\ProductImage\UploadProductImageRequest;

/**
 * Tenant-facing product image controller.
 *
 * Note: this controller extends App\Http\Controllers\Controller (not
 * BaseModule's BaseController) because ProductMediaServiceInterface does
 * not extend BaseServiceInterface, and BaseController requires
 * getService() to return a BaseServiceInterface — the narrowing caused a
 * fatal incompatible-return-type error that broke php artisan route:list
 * repo-wide. This controller uses ApiResponseTrait directly for response
 * helpers, matching the Brand VendorController pattern from 034.
 */
class ProductImageController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected ProductMediaServiceInterface $mediaService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.products.update'])->only(['upload', 'reorder', 'delete']);
        // Keep missing and foreign products indistinguishable, even for malformed requests.
        $this->middleware(function (Request $request, Closure $next): mixed {
            if (! $this->mediaService->ownsProduct($this->resolvedTenantId(), (int) $request->route('productId'))) {
                return $this->errorResponse([], __('product::app.products.not-found'), 404);
            }

            return $next($request);
        })->only(['upload', 'reorder', 'delete']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function upload(int $productId, UploadProductImageRequest $request): JsonResponse
    {
        try {
            $image = $this->mediaService->upload($productId, $request->validated('file'), [
                'alt_text' => $request->validated('alt_text'),
            ]);

            return $this->successResponse(['id' => $image->id, 'url' => $image->url], __('product::app.products.image-uploaded'), 201);
        } catch (\Exception $e) {
            return $this->mediaError($e);
        }
    }

    public function reorder(int $productId, ReorderProductImagesRequest $request): JsonResponse
    {
        try {
            $this->mediaService->reorder($productId, $request->orderedIds());

            return $this->messageResponse(__('product::app.products.images-reordered'), true, 200);
        } catch (\Exception $e) {
            return $this->mediaError($e);
        }
    }

    public function delete(int $productId, int $imageId): JsonResponse
    {
        try {
            $this->mediaService->delete($productId, $imageId);

            return $this->messageResponse(__('product::app.products.image-deleted'), true, 200);
        } catch (\Exception $e) {
            return $this->mediaError($e);
        }
    }

    private function mediaError(\Exception $error): JsonResponse
    {
        if ($error instanceof ModelNotFoundException) {
            return $this->errorResponse([], __('product::app.products.not-found'), 404);
        }

        report($error);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }
}
