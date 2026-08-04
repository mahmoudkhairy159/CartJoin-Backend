<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Repositories;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Prettus\Repository\Eloquent\BaseRepository;

abstract class CustomBaseRepository extends BaseRepository
{
    use UploadFileTrait;

    abstract public function model(): string;

    /**
     * Map of [ requestInputName => modelAttributeName ] for file uploads.
     * Override in subclasses to handle additional file fields.
     *
     * Examples:
     *   ['image' => 'image']                             — single image
     *   ['image' => 'image', 'cover' => 'cover_image']   — two files
     *   ['avatar' => 'avatar', 'document' => 'doc_path'] — different names
     */
    protected function fileFields(): array
    {
        return ['image' => 'image'];
    }

    /**
     * Get all records with filtering, relationships, and sorting.
     * Returns an unexecuted Builder so the caller can paginate or get all.
     */
    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->filter($filters);
        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Get one record by ID with optional relationships and field selection.
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }

    /**
     * Create a new record wrapped in a transaction.
     * Resolves all file uploads declared in fileFields() BEFORE create so
     * the stored paths are persisted to the database.
     * Returns the created model, or false on failure.
     */
    public function createOne(array $data)
    {
        try {
            DB::beginTransaction();
            foreach ($this->fileFields() as $inputKey => $attributeKey) {
                if (request()->hasFile($inputKey)) {
                    $data[$attributeKey] = $this->uploadFile(
                        request()->file($inputKey),
                        $this->model->getFilesDirectory()
                    );
                }
            }
            $created = $this->model->create($data);
            DB::commit();

            return $created;
        } catch (\Throwable $th) {
            DB::rollBack();
            report($th); // REQ-055-001 — observable failure logging (was silently discarded)

            return false;
        }
    }

    /**
     * Update a record by ID wrapped in a transaction.
     * For each file field: if a new file was uploaded, delete the old one
     * (if it exists) and store the replacement before updating.
     * Returns bool, or false on failure.
     */
    public function updateOne(array $data, $id)
    {
        try {
            DB::beginTransaction();
            $model = $this->model->findOrFail($id);
            foreach ($this->fileFields() as $inputKey => $attributeKey) {
                if (request()->hasFile($inputKey)) {
                    if ($model->{$attributeKey}) {
                        $this->deleteFile($model->{$attributeKey});
                    }
                    $data[$attributeKey] = $this->uploadFile(
                        request()->file($inputKey),
                        $this->model->getFilesDirectory()
                    );
                }
            }
            $updated = $model->update($data);
            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();
            report($th); // REQ-055-001 — observable failure logging (was silently discarded)

            return false;
        }
    }

    /**
     * Delete a record by ID wrapped in a transaction.
     * Iterates all attribute names declared in fileFields() (the map values)
     * to clean up every associated file, not just the default 'image'.
     * Returns bool, or false on failure.
     */
    public function deleteOne($id)
    {
        try {
            DB::beginTransaction();
            $model = $this->model->findOrFail($id);
            foreach (array_values($this->fileFields()) as $attributeKey) {
                if ($model->{$attributeKey}) {
                    $this->deleteFile($model->{$attributeKey});
                }
            }
            $deleted = $model->delete();
            DB::commit();

            return $deleted;
        } catch (\Throwable $th) {
            DB::rollBack();
            report($th); // REQ-055-001 — observable failure logging (was silently discarded)

            return false;
        }
    }

    /**
     * Upload multiple files from an array-type request input.
     * Returns an array of stored paths.
     */
    protected function uploadMultipleFiles(string $inputKey, string $directory): array
    {
        $paths = [];
        if (request()->hasFile($inputKey)) {
            foreach ((array) request()->file($inputKey) as $file) {
                $paths[] = $this->uploadFile($file, $directory);
            }
        }

        return $paths;
    }

    /**
     * Count records matching filters (used for export estimation).
     */
    public function countForExport(array $filters = []): int
    {
        if (! empty($filters)) {
            return $this->model->filter($filters)->count();
        }

        return $this->model->newQuery()->count();
    }

    /**
     * Apply with(), withCount(), and select() to a query builder.
     */
    protected function applyQueryOptions(Builder $query, array $with, array $selected, array $withCount): void
    {
        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }
    }

    /**
     * Apply orderBy to a query, defaulting to created_at desc.
     */
    protected function applySorting(Builder $query, ?string $sortBy, string $sortDirection): void
    {
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);

            return;
        }

        $query->orderBy('created_at', $sortDirection);
    }
}
