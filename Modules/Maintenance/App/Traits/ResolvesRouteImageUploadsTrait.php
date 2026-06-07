<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Traits;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

trait ResolvesRouteImageUploadsTrait
{
    use UploadFileTrait;

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $imageFields
     */
    protected function applyRouteImageFields(array &$data, Model $model, array $imageFields, string $filesDirectory): void
    {
        foreach ($imageFields as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                unset($data[$field]);

                continue;
            }

            $incoming = $data[$field];
            if (! $incoming instanceof UploadedFile && ! is_string($incoming)) {
                unset($data[$field]);

                continue;
            }

            $existingPath = $model->{$field};
            $newPath = $this->resolveUploadedOrPresignedFile($incoming, $filesDirectory, $model);

            if ($existingPath && $existingPath !== $newPath) {
                $this->deleteFile($existingPath);
            }

            $data[$field] = $newPath;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $imageFields
     */
    protected function extractRouteImageFields(array &$data, array $imageFields): array
    {
        $imageData = [];

        foreach ($imageFields as $field) {
            if (array_key_exists($field, $data)) {
                $imageData[$field] = $data[$field];
                unset($data[$field]);
            }
        }

        return $imageData;
    }

    /**
     * @param  array<string, mixed>  $imageData
     * @param  array<int, string>  $imageFields
     */
    protected function persistRouteImageFields(Model $model, array $imageData, array $imageFields, string $filesDirectory): void
    {
        $updates = [];

        foreach ($imageFields as $field) {
            if (! array_key_exists($field, $imageData) || $imageData[$field] === null || $imageData[$field] === '') {
                continue;
            }

            $incoming = $imageData[$field];
            if (! $incoming instanceof UploadedFile && ! is_string($incoming)) {
                continue;
            }

            $updates[$field] = $this->resolveUploadedOrPresignedFile($incoming, $filesDirectory, $model);
        }

        if ($updates !== []) {
            $model->fill($updates);
            $model->save();
        }
    }
}
