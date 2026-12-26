<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Repositories\ProductImageRepository;
use Modules\Product\App\Repositories\ProductRepository;

class ProductMediaService implements ProductMediaServiceInterface
{
    public function __construct(
        protected ProductImageRepository $imageRepository,
        private readonly ProductRepository $products,
    ) {}

    public function ownsProduct(int $tenantId, int $productId): bool
    {
        return $this->products->existsForTenant($tenantId, $productId);
    }

    public function upload(int $productId, UploadedFile $file, array $meta = []): Model
    {
        return app(ProductReviewServiceInterface::class)->edit($productId, function () use ($productId, $file, $meta) {
            $path = $this->imageRepository->uploadFile($file, ProductImage::FILES_DIRECTORY);

            $image = $this->imageRepository->createOne([
                'product_id' => $productId,
                'variant_id' => $meta['variant_id'] ?? null,
                'path' => $path,
                'alt_text' => $meta['alt_text'] ?? null,
                'sort_order' => $meta['sort_order'] ?? 0,
                'is_primary' => 0,
            ]);

            // First image auto-becomes primary.
            $total = $this->imageRepository->countForProduct($productId);
            if ($total === 1) {
                $this->imageRepository->markPrimary($image->id, $productId);
            }

            return $image->fresh();
        });
    }

    public function reorder(int $productId, array $orderedIds): void
    {
        app(ProductReviewServiceInterface::class)->edit($productId, fn () => $this->imageRepository->reorder($productId, $orderedIds));
    }

    public function delete(int $productId, int $imageId): bool
    {
        return app(ProductReviewServiceInterface::class)->edit($productId, function () use ($productId, $imageId) {
            $image = $this->imageRepository->getOneById($imageId);
            if (! $image || (int) $image->product_id !== $productId) {
                throw (new ModelNotFoundException)->setModel(ProductImage::class, [$imageId]);
            }

            if ($image->path) {
                // ProductImage uses UploadFileTrait, so deleteFile() is available on the instance.
                $path = $image->path;
                DB::afterCommit(function () use ($image, $path): void {
                    try {
                        $image->deleteFile($path);
                    } catch (\Throwable $error) {
                        report($error);
                    }
                });
            }

            $wasPrimary = $image->is_primary;
            $productId = $image->product_id;

            $deleted = (bool) $image->delete();

            if ($deleted && $wasPrimary) {
                // `model()` returns the class *name* (BaseRepository declares it
                // `: string`), so chaining a query off it fataled with
                // "Call to a member function where() on string" on every
                // primary-image delete.
                $next = $this->imageRepository->model()::query()
                    ->where('product_id', $productId)
                    ->orderBy('sort_order')
                    ->first();
                if ($next) {
                    $next->update(['is_primary' => true]);
                }
            }

            return $deleted;
        });
    }
}
