<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Prettus\Repository\Eloquent\BaseRepository;

abstract class CustomBaseRepository extends BaseRepository
{
    use UploadFileTrait;

    abstract public function model(): string;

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
     * Returns the created model, or false on failure.
     */
    public function createOne(array $data)
    {
        try {
            DB::beginTransaction();
            $created = $this->model->create($data);
            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), $this->model->getFilesDirectory());
            }
            DB::commit();

            return $created;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * Update a record by ID wrapped in a transaction.
     * Returns bool, or false on failure.
     */
    public function updateOne(array $data, $id)
    {
        try {
            DB::beginTransaction();
            $model = $this->model->findOrFail($id);
            if (request()->hasFile('image')) {
                if ($model->image) {
                    $this->deleteFile($model->image);
                }
                $data['image'] = $this->uploadFile(request()->file('image'), $this->model->getFilesDirectory());
            }
            $updated = $model->update($data);
            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * Delete a record by ID wrapped in a transaction.
     * Returns bool, or false on failure.
     */
    public function deleteOne($id)
    {
        try {
            DB::beginTransaction();
            $model = $this->model->findOrFail($id);
            if ($model->image) {
                $this->deleteFile($model->image);
            }
            $deleted = $model->delete();
            DB::commit();

            return $deleted;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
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
