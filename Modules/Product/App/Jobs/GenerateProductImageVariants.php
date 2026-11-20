<?php

declare(strict_types=1);

namespace Modules\Product\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;

final class GenerateProductImageVariants implements ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $productId,
        public readonly string $path,
        public readonly ?int $imageId = null,
    ) {}

    public function handle(ResponsiveImageService $images): void
    {
        $product = Product::query()->where('tenant_id', $this->tenantId)->whereKey($this->productId);
        if ($this->imageId !== null && ! $product->exists()) {
            return;
        }

        $target = $this->imageId === null
            ? $product->where('image', $this->path)
            : ProductImage::query()->where('product_id', $this->productId)->whereKey($this->imageId)->where('path', $this->path);

        $asset = $target->first(['image_variants', $this->imageId === null ? 'image' : 'path']);
        if ($asset === null || $asset->storedImageVariants() !== []) {
            return;
        }

        $variants = $images->generate('s3', $this->path, preserveOriginal: false);
        if ($variants !== []) {
            // A replacement during encoding has a different path and never inherits these variants.
            $target->toBase()->update([
                'image_variants' => json_encode(['source' => $this->path, 'variants' => $variants], JSON_THROW_ON_ERROR),
            ]);
        }
    }
}
