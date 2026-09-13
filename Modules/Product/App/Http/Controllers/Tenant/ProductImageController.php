<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Models\Product;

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
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function loadOwnedProduct(int $productId): Product
    {
        return Product::where('id', $productId)
            ->where('tenant_id', $this->resolvedTenantId())
            ->firstOrFail();
    }

    public function upload(int $productId, Request $request): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $request->validate([
                'file' => ['required', 'image'],
                'alt_text' => ['nullable', 'string', 'max:255'],
            ]);

            $image = $this->mediaService->upload($productId, $request->file('file'), [
                'alt_text' => $request->input('alt_text'),
            ]);

            return $this->successResponse(['id' => $image->id, 'url' => $image->url], __('product::app.products.image-uploaded'), 201);
        } catch (\Exception $e) {
            // firstOrFail()/findOrFail() raise ModelNotFoundException, whose
            // message ("No query results for model [...]") does not contain
            // "not found" — so an unknown or out-of-scope product answered
            // 500 instead of the 404 the surface promises.
            if ($e instanceof ModelNotFoundException
                || str_contains(strtolower($e->getMessage()), 'not found')) {
                return $this->errorResponse([], __('product::app.products.not-found'), 404);
            }

            return $this->errorResponse([$e->getMessage() ?? ''], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function reorder(int $productId, Request $request): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $request->validate(['ids' => ['required', 'array']]);
            $this->mediaService->reorder($productId, $request->input('ids'));

            return $this->messageResponse(__('product::app.products.images-reordered'), true, 200);
        } catch (\Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse([], __('product::app.products.not-found'), 404);
            }

            return $this->errorResponse([$e->getMessage() ?? ''], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function delete(int $productId, int $imageId): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $this->mediaService->delete($productId, $imageId);

            return $this->messageResponse(__('product::app.products.image-deleted'), true, 200);
        } catch (\Exception $e) {
            // firstOrFail()/findOrFail() raise ModelNotFoundException, whose
            // message ("No query results for model [...]") does not contain
            // "not found" — so an unknown or out-of-scope product answered
            // 500 instead of the 404 the surface promises.
            if ($e instanceof ModelNotFoundException
                || str_contains(strtolower($e->getMessage()), 'not found')) {
                return $this->errorResponse([], __('product::app.products.not-found'), 404);
            }

            return $this->errorResponse([$e->getMessage() ?? ''], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
