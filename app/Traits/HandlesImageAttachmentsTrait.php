<?php

declare(strict_types=1);

namespace App\Traits;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

trait HandlesImageAttachmentsTrait
{
    use UploadFileTrait;

    /**
     * @param  array<int, array{key?: string, id?: int|string, order?: int|string, position?: int|string}>  $images
     * @param  array<int, int|string>  $deletedImageIds
     * @param  array<string, mixed>  $extraInsertColumns
     */
    protected function processImagesArray(
        Model $model,
        array $images,
        array $deletedImageIds,
        string $imageModelClass,
        string $foreignKey,
        ?string $baseImageColumn = 'base_image',
        array $extraInsertColumns = []
    ): void {
        $copiedPaths = [];

        DB::beginTransaction();

        try {
            usort(
                $images,
                static fn (array $a, array $b): int => (int) ($a['order'] ?? $a['position'] ?? 0) <=> (int) ($b['order'] ?? $b['position'] ?? 0)
            );

            foreach ($images as $imageData) {
                $position = (int) ($imageData['order'] ?? $imageData['position'] ?? 0);

                if (isset($imageData['key']) && is_string($imageData['key'])) {
                    $finalPath = $this->moveTempFileToModel($imageData['key'], $model);
                    $copiedPaths[] = $finalPath;

                    $payload = array_merge([
                        $foreignKey => $model->getKey(),
                        'image' => $finalPath,
                    ], $extraInsertColumns);

                    if ($position > 0) {
                        $payload['order'] = $position;
                    }

                    $imageModelClass::create($payload);

                    continue;
                }

                if (isset($imageData['id'])) {
                    $existingImage = $imageModelClass::where('id', (int) $imageData['id'])
                        ->where($foreignKey, $model->getKey())
                        ->first();

                    if (! $existingImage) {
                        throw new Exception("Image id {$imageData['id']} does not exist or does not belong to this model");
                    }

                    $updateData = [];
                    if ($position > 0) {
                        $updateData['order'] = $position;
                    }
                    if (array_key_exists('updated_by', $extraInsertColumns)) {
                        $updateData['updated_by'] = $extraInsertColumns['updated_by'];
                    }

                    if ($updateData !== []) {
                        $existingImage->update($updateData);
                    }
                }
            }

            $this->deleteImagesByIds($model, $deletedImageIds, $imageModelClass, $foreignKey);

            if ($baseImageColumn !== null) {
                $this->syncBaseImageFromGallery($model, $imageModelClass, $foreignKey, $baseImageColumn);
            }

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();

            foreach ($copiedPaths as $copiedPath) {
                try {
                    $this->deleteFile($copiedPath);
                } catch (\Throwable $ignored) {
                }
            }

            throw $e;
        }
    }

    protected function moveTempSingleFile(string $tempKey, Model $model): string
    {
        return $this->moveTempFileToModel($tempKey, $model);
    }

    /**
     * @param  array<int, int|string>  $imageIds
     */
    protected function deleteImagesByIds(
        Model $model,
        array $imageIds,
        string $imageModelClass,
        string $foreignKey
    ): void {
        if ($imageIds === []) {
            return;
        }

        $ids = array_map(static fn (int|string $id): int => (int) $id, $imageIds);
        $imagesToDelete = $imageModelClass::where($foreignKey, $model->getKey())
            ->whereIn('id', $ids)
            ->get();

        foreach ($imagesToDelete as $image) {
            if (! empty($image->image)) {
                $this->deleteFile($image->image);
            }
        }

        $imageModelClass::where($foreignKey, $model->getKey())
            ->whereIn('id', $ids)
            ->delete();
    }

    protected function syncBaseImageFromGallery(
        Model $model,
        string $imageModelClass,
        string $foreignKey,
        string $baseImageColumn = 'base_image'
    ): void {
        if (! array_key_exists($baseImageColumn, $model->getAttributes())) {
            return;
        }

        $firstImage = $imageModelClass::where($foreignKey, $model->getKey())
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        $newBaseImage = $firstImage?->image;

        if ($model->{$baseImageColumn} !== $newBaseImage) {
            $model->{$baseImageColumn} = $newBaseImage;
            $model->save();
        }
    }

    /**
     * @param  array<int, mixed>|null  $images
     */
    protected function isPresignedImagesPayload(?array $images): bool
    {
        if (! is_array($images) || $images === []) {
            return false;
        }

        foreach ($images as $imageItem) {
            if (is_string($imageItem) && $this->isPresignedFileKey($imageItem)) {
                return true;
            }

            if (! is_array($imageItem)) {
                continue;
            }

            if (isset($imageItem['key']) && is_string($imageItem['key'])) {
                return true;
            }
        }

        return false;
    }
}
