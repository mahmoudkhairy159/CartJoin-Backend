<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\ProductImageRepositoryInterface;
use Modules\Product\App\Models\ProductImage;
use RuntimeException;

class ProductImageRepository extends CustomBaseRepository implements ProductImageRepositoryInterface
{
    public function model(): string
    {
        return ProductImage::class;
    }

    public function fileFields(): array
    {
        return ['file' => 'path'];
    }

    public function addToGallery(int $productId, UploadedFile $file, ?int $variantId, ?string $altText, int $sortOrder): ProductImage
    {
        // Upload inside the review transaction so rollback cleanup covers
        // the original. Generic createOne would read the multipart file again.
        $image = new ProductImage([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'path' => $this->uploadFile($file, ProductImage::FILES_DIRECTORY),
            'alt_text' => $altText,
            'sort_order' => $sortOrder,
            'is_primary' => false,
        ]);
        if (! $image->save()) {
            throw new RuntimeException('Could not add the gallery image.');
        }

        return $image;
    }

    public function findInGallery(int $productId, int $imageId, bool $lock = false): ProductImage
    {
        return ProductImage::query()->where('product_id', $productId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($imageId);
    }

    public function markPrimary(int $imageId, int $productId): void
    {
        DB::transaction(function () use ($imageId, $productId): void {
            $this->findInGallery($productId, $imageId, lock: true);
            ProductImage::query()->where('product_id', $productId)->where('is_primary', true)->update(['is_primary' => false]);
            ProductImage::query()->where('product_id', $productId)->whereKey($imageId)->update(['is_primary' => true]);
        });
    }

    public function remove(ProductImage $image): void
    {
        if (! $image->delete()) {
            throw new RuntimeException('Could not remove the gallery image.');
        }
    }

    public function promoteNext(int $productId): void
    {
        $next = ProductImage::query()->where('product_id', $productId)
            ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->first();
        if ($next && ! $next->update(['is_primary' => true])) {
            throw new RuntimeException('Could not select the next gallery image.');
        }
    }

    public function reorder(int $productId, array $orderedIds): void
    {
        DB::transaction(function () use ($productId, $orderedIds): void {
            $positions = [];
            foreach ($orderedIds as $index => $id) {
                $positions[(int) $id] = (int) $index;
            }
            foreach (array_chunk($positions, 200, true) as $batch) {
                $cases = [];
                foreach ($batch as $id => $position) {
                    // Both operands are normalized integers. The product and
                    // list of allowed row IDs remain bound query parameters.
                    $cases[] = sprintf('WHEN %d THEN %d', $id, $position);
                }
                ProductImage::query()->where('product_id', $productId)->whereIn('id', array_keys($batch))
                    ->update(['sort_order' => DB::raw('CASE id '.implode(' ', $cases).' ELSE sort_order END')]);
            }
        });
    }

    /**
     * Count total images belonging to a product.
     */
    public function countForProduct(int $productId): int
    {
        return $this->model->where('product_id', $productId)->count();
    }
}
