<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\ProductImage;

class ProductImageRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductImage::class;
    }

    public function fileFields(): array
    {
        return ['file' => 'path'];
    }

    /**
     * Promote one image to primary and demote the rest for the product.
     */
    public function markPrimary(int $imageId, int $productId): void
    {
        $this->model->where('product_id', $productId)->update(['is_primary' => 0]);
        $this->model->where('id', $imageId)->update(['is_primary' => 1]);
    }

    /**
     * Reorder images within a product by an ordered list of ids.
     */
    public function reorder(int $productId, array $orderedIds): void
    {
        foreach ($orderedIds as $index => $id) {
            $this->model
                ->where('id', $id)
                ->where('product_id', $productId)
                ->update(['sort_order' => $index]);
        }
    }
}
