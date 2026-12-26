<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

interface ProductMediaServiceInterface
{
    public function ownsProduct(int $tenantId, int $productId): bool;

    /**
     * Upload a media item for a product. The first image auto-becomes primary.
     */
    public function upload(int $productId, UploadedFile $file, array $meta = []): Model;

    /**
     * Reorder images within a product by an ordered list of ids.
     */
    public function reorder(int $productId, array $orderedIds): void;

    /**
     * Delete a single image (and its stored file).
     * Verifies the image belongs to the specified parent product before acting.
     */
    public function delete(int $productId, int $imageId): bool;
}
