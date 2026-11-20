<?php

declare(strict_types=1);

namespace Modules\Product\App\Observers;

use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Jobs\GenerateProductImageVariants;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;

final class ProductImageVariantsObserver
{
    public function saving(Product|ProductImage $asset): void
    {
        if ($asset->exists && $asset->isDirty(['image', 'path'])) {
            $path = $asset instanceof Product ? $asset->image : $asset->path;
            $asset->image_variants = ['source' => $path, 'variants' => []];
        }
    }

    public function created(Product|ProductImage $asset): void
    {
        $this->schedule($asset);
    }

    public function updated(Product|ProductImage $asset): void
    {
        if ($asset->wasChanged(['image', 'path'])) {
            $this->schedule($asset);
        }
    }

    private function schedule(Product|ProductImage $asset): void
    {
        $path = $asset instanceof Product ? $asset->image : $asset->path;
        if (! is_string($path) || str_contains($path, '://') || ! ResponsiveImageService::mayBeRaster($path)) {
            return;
        }

        if ($asset instanceof Product) {
            GenerateProductImageVariants::dispatch((int) $asset->tenant_id, (int) $asset->id, $path)->onQueue('maintenance')->afterCommit();

            return;
        }

        $tenantId = Product::query()->whereKey($asset->product_id)->value('tenant_id');
        if ($tenantId !== null) {
            GenerateProductImageVariants::dispatch((int) $tenantId, (int) $asset->product_id, $path, (int) $asset->id)->onQueue('maintenance')->afterCommit();
        }
    }
}
