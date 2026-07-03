<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\resources\Tenant\Product\ProductVariantResource;

class ProductImageController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductMediaServiceInterface $mediaService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.products.update'])->only(['upload', 'reorder', 'delete']);
    }

    protected function getService(): ProductMediaServiceInterface
    {
        return $this->mediaService;
    }

    protected function resourceClass(): string
    {
        return ProductVariantResource::class; // unused; satisfies base
    }

    protected function collectionClass(): string
    {
        return ProductVariantResource::class;
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = Auth::guard($this->guard)->user()?->tenant_id;
        abort_if($tenantId === null, 401);

        return (int) $tenantId;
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
            return $this->handleNotFoundException($e);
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
            return $this->internalServerErrorResponse($e);
        }
    }

    public function delete(int $productId, int $imageId): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $this->mediaService->delete($imageId);

            return $this->messageResponse(__('product::app.products.image-deleted'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
