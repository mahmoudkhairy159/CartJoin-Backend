<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Repositories\ProductImageRepository;

class ProductMediaService implements ProductMediaServiceInterface
{
    public function __construct(
        protected ProductImageRepository $imageRepository
    ) {}

    public function upload(int $productId, UploadedFile $file, array $meta = []): Model
    {
        $path = $file->hashName();
        $directory = ProductImage::FILES_DIRECTORY;
        Storage::disk('s3')->put("{$directory}/{$path}", $file->get());

        $image = $this->imageRepository->createOne([
            'product_id' => $productId,
            'variant_id' => $meta['variant_id'] ?? null,
            'path' => "{$directory}/{$path}",
            'alt_text' => $meta['alt_text'] ?? null,
            'sort_order' => $meta['sort_order'] ?? 0,
            'is_primary' => 0,
        ]);

        // First image auto-becomes primary.
        $total = ProductImage::where('product_id', $productId)->count();
        if ($total === 1) {
            $this->imageRepository->markPrimary($image->id, $productId);
        }

        return $image->fresh();
    }

    public function reorder(int $productId, array $orderedIds): void
    {
        $this->imageRepository->reorder($productId, $orderedIds);
    }

    public function delete(int $imageId): bool
    {
        $image = ProductImage::find($imageId);
        if (! $image) {
            throw new Exception(__('product::app.products.image-not-found'));
        }

        if ($image->path) {
            // ProductImage uses UploadFileTrait, so deleteFile() is available on the instance.
            $image->deleteFile($image->path);
        }

        return (bool) $image->delete();
    }
}
