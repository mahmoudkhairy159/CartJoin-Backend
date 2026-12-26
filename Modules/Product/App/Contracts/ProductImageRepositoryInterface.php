<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Product\App\Models\ProductImage;

interface ProductImageRepositoryInterface extends CrudRepositoryInterface
{
    public function addToGallery(int $productId, UploadedFile $file, ?int $variantId, ?string $altText, int $sortOrder): ProductImage;

    public function findInGallery(int $productId, int $imageId, bool $lock = false): ProductImage;

    public function markPrimary(int $imageId, int $productId): void;

    public function remove(ProductImage $image): void;

    public function promoteNext(int $productId): void;

    public function reorder(int $productId, array $orderedIds): void;

    public function countForProduct(int $productId): int;
}
