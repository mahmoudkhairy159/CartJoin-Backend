<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\ProductImageRepositoryInterface;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;

class ProductMediaService implements ProductMediaServiceInterface
{
    public function __construct(
        protected ProductImageRepositoryInterface $imageRepository,
        private readonly ProductReviewServiceInterface $review,
        private readonly ProductRepositoryInterface $products,
    ) {}

    public function ownsProduct(int $tenantId, int $productId): bool
    {
        return $this->products->existsForTenant($tenantId, $productId);
    }

    public function upload(int $productId, UploadedFile $file, array $meta = []): Model
    {
        return $this->review->edit($productId, function () use ($productId, $file, $meta) {
            $image = $this->imageRepository->addToGallery(
                $productId, $file,
                isset($meta['variant_id']) ? (int) $meta['variant_id'] : null,
                $meta['alt_text'] ?? null,
                (int) ($meta['sort_order'] ?? 0),
            );

            // First image auto-becomes primary.
            $total = $this->imageRepository->countForProduct($productId);
            if ($total === 1) {
                $this->imageRepository->markPrimary($image->id, $productId);
            }

            return $this->imageRepository->findInGallery($productId, (int) $image->id);
        });
    }

    public function reorder(int $productId, array $orderedIds): void
    {
        $this->review->edit($productId, fn () => $this->imageRepository->reorder($productId, $orderedIds));
    }

    public function delete(int $productId, int $imageId): bool
    {
        return $this->review->edit($productId, function () use ($productId, $imageId) {
            $image = $this->imageRepository->findInGallery($productId, $imageId, lock: true);
            $wasPrimary = $image->is_primary;
            $this->imageRepository->remove($image);
            if ($wasPrimary) {
                $this->imageRepository->promoteNext($productId);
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

            return true;
        });
    }
}
