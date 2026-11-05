<?php

declare(strict_types=1);

namespace Modules\Product\App\Services\ProductMedia;

use Illuminate\Http\UploadedFile;
use Modules\Product\App\Models\Product;

/**
 * Resolves the media payloads of a product write into gallery rows.
 *
 * Store/update accept two upload fields alongside the scalar attributes:
 *
 * - `image`   — the legacy single cover image. The base repository already
 *   uploads it straight onto `products.image` via `fileFields()`; this
 *   handler does not touch it.
 * - `images`  — an array of image files that become `product_images` rows
 *   (the gallery), sharing the same pipeline as the dedicated
 *   `/{productId}/images` upload endpoint: `ProductMediaService::upload()`
 *   assigns `sort_order` sequentially and auto-marks the first row primary.
 *
 * Cover vs gallery stay independent: `image` keeps feeding the products
 * column (legacy surfaces render it), `images[]` feeds the gallery tab.
 */
class ProductMediaInputHandler
{
    /** Maximum number of gallery images accepted per write. */
    public const MAX_IMAGES = 10;

    public function __construct(
        protected \Modules\Product\App\Contracts\ProductMediaServiceInterface $mediaService
    ) {}

    /**
     * Persist every uploaded `images[]` file as a gallery row.
     * Returns the number of rows created.
     */
    public function handleGalleryUploads(Product $product, array $data): int
    {
        $files = $data['images'] ?? null;
        if (! is_array($files) || $files === []) {
            return 0;
        }

        $created = 0;
        $startOrder = (int) ($product->images()->count());
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $this->mediaService->upload($product->id, $file, [
                'sort_order' => $startOrder + $created,
            ]);
            $created++;
        }

        return $created;
    }
}
