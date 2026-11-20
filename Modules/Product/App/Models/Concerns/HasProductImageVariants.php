<?php

declare(strict_types=1);

namespace Modules\Product\App\Models\Concerns;

use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Models\ProductImage;

trait HasProductImageVariants
{
    public function imageVariantUrls(): array
    {
        return ResponsiveImageService::urls($this->storedImageVariants(), $this->getFileUrl(...));
    }

    public function storedImageVariants(): array
    {
        $metadata = $this->getAttribute('image_variants');
        $path = $this->getAttributes()[$this instanceof ProductImage ? 'path' : 'image'] ?? null;

        return $path !== null && ($metadata['source'] ?? null) === $path ? ($metadata['variants'] ?? []) : [];
    }
}
