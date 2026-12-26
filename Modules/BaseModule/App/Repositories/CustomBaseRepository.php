<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Models\Concerns\BelongsToCurrentTenant;
use App\Scopes\ActiveScope;
use App\Services\Tenancy\CentralTenantService;
use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Prettus\Repository\Eloquent\BaseRepository;

abstract class CustomBaseRepository extends BaseRepository implements CrudRepositoryInterface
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
        $query = $this->applyTenantPredicate($this->model->filter($filters));
        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Get one record by ID with optional relationships and field selection.
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = []): ?Model
    {
        $query = $this->applyTenantPredicate($this->model->newQuery())->where('id', $id);
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }

    /**
     * Create a new record wrapped in a transaction.
     * Resolves all file uploads declared in fileFields() BEFORE create so
     * the stored paths are persisted to the database.
     * Returns the created model, or false on failure.
     */
    public function createOne(array $data): Model|false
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
            // A FormRequest field validated as `nullable` still lands here as an
            // explicit `null` whenever the client sends the key at all (every
            // untouched optional number/select control in the Angular forms
            // does). `Model::create()` then inserts that `null` verbatim,
            // clobbering any NOT-NULL-with-a-default column (e.g. Product's
            // `weight_unit`/`sort_order`) with a hard SQL constraint violation
            // instead of letting the column's own default apply — which is
            // what "nullable" actually meant to the caller. Dropping null
            // values on CREATE is safe for every column: a genuinely nullable
            // column with no default still ends up NULL when the key is
            // simply absent, so this only changes behavior for the buggy case.
            $created = $this->model->create(array_filter($data, static fn ($value) => $value !== null));
            // Eloquent returns a model even when a creating listener rejects the insert.
            if (! $created->exists) {
                DB::rollBack();

                return false;
            }
            DB::commit();

            return $created;
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof ValidationException) {
                throw $th;
            }
            report($th); // REQ-055-001 — observable failure logging (was silently discarded)

            return false;
        }
    }

    /**
     * Update a record by ID wrapped in a transaction.
     * Store replacements before the write and remove old files after commit.
     * Returns bool, or false on failure.
     */
    public function updateOne(array $data, $id): bool
    {
        try {
            DB::beginTransaction();
            $fileFields = $this->fileFields();
            $model = $this->applyTenantPredicate($this->model->newQuery())
                ->when($fileFields !== [], fn ($query) => $query->lockForUpdate())
                ->findOrFail($id);
            $previousFiles = [];
            foreach ($fileFields as $inputKey => $attributeKey) {
                if (request()->hasFile($inputKey)) {
                    if ($model->{$attributeKey}) {
                        $previousFiles[] = $model->{$attributeKey};
                    }
                    $data[$attributeKey] = $this->uploadFile(
                        request()->file($inputKey),
                        $this->model->getFilesDirectory()
                    );
                }
            }
            $updated = $model->update($data);
            if (! $updated) {
                DB::rollBack();

                return false;
            }
            if ($previousFiles !== []) {
                DB::afterCommit(fn () => $this->deleteMultipleFiles(array_unique($previousFiles)));
            }
            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof ValidationException) {
                throw $th;
            }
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
    public function deleteOne($id): ?bool
    {
        try {
            DB::beginTransaction();
            $fileFields = array_values($this->fileFields());
            $model = $this->applyTenantPredicate($this->model->newQuery())
                ->when($fileFields !== [], fn ($query) => $query->lockForUpdate())
                ->findOrFail($id);
            $files = [];
            foreach ($fileFields as $attributeKey) {
                if ($model->{$attributeKey}) {
                    $files[] = $model->{$attributeKey};
                }
            }
            $deleted = $model->delete();
            if (! $deleted) {
                DB::rollBack();

                return false;
            }
            if ($files !== []) {
                DB::afterCommit(fn () => $this->deleteMultipleFiles(array_unique($files)));
            }
            DB::commit();

            return $deleted;
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof ValidationException) {
                throw $th;
            }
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
            return $this->applyTenantPredicate($this->model->filter($filters))->count();
        }

        return $this->applyTenantPredicate($this->model->newQuery())->count();
    }

    /**
     * Apply with(), withCount(), and select() to a query builder.
     *
     * Select must run before withCount so aggregate subselects are appended
     * instead of being wiped by a later select().
     */
    protected function applyQueryOptions(Builder $query, array $with, array $selected, array $withCount): void
    {
        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }
    }

    /**
     * Apply orderBy to a query, defaulting to created_at desc.
     *
     * $sortBy must already be allowlisted by the controller. This method still
     * rejects non-identifier values so a stray caller cannot inject SQL.
     */
    protected function applySorting(Builder $query, ?string $sortBy, string $sortDirection): void
    {
        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';
        $model = $query->getModel();

        if (! is_string($sortBy) || $sortBy === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $sortBy) !== 1) {
            $this->applyDefaultSorting($query, $model, $direction);

            return;
        }

        // The controller whitelist names the timestamp pair for every list;
        // a model without timestamps has neither column, so fall back rather
        // than fail the query.
        if (in_array($sortBy, ['created_at', 'updated_at'], true) && ! $model->usesTimestamps()) {
            $this->applyDefaultSorting($query, $model, $direction);

            return;
        }

        $translated = property_exists($model, 'translatedAttributes')
            ? (array) $model->translatedAttributes
            : [];
        if (in_array($sortBy, $translated, true) && method_exists($model, 'translations')) {
            $this->applyTranslatedSorting($query, $model, $sortBy, $direction);
            $this->applyStableIdTiebreaker($query, $model, $sortBy, $direction);

            return;
        }

        if (str_ends_with($sortBy, '_count')) {
            $query->orderBy($sortBy, $direction);
            $this->applyStableIdTiebreaker($query, $model, $sortBy, $direction);

            return;
        }

        $query->orderBy($this->qualifyOrderColumn($query, $model, $sortBy), $direction);
        $this->applyStableIdTiebreaker($query, $model, $sortBy, $direction);
    }

    protected function applyDefaultSorting(Builder $query, Model $model, string $direction): void
    {
        // A model without timestamps (attribute_values) has no created_at to
        // order by; its key is the only stable newest-first proxy it has.
        $column = $model->usesTimestamps() ? 'created_at' : $model->getKeyName();

        $query->orderBy($this->qualifyOrderColumn($query, $model, $column), $direction);
        $this->applyStableIdTiebreaker($query, $model, $column, $direction);
    }

    /**
     * Keep pagination stable when several rows share the same sort value.
     */
    protected function applyStableIdTiebreaker(Builder $query, Model $model, string $sortBy, string $direction): void
    {
        if ($sortBy === $model->getKeyName()) {
            return;
        }

        $query->orderBy($this->qualifyOrderColumn($query, $model, $model->getKeyName()), $direction);
    }

    /**
     * Qualify an order column from the query FROM clause, not the model table.
     *
     * MorphTo withCount can mutate the shared model table to laravel_reserved_N;
     * ordering via qualifyColumn() would then reference a non-existent alias.
     */
    protected function qualifyOrderColumn(Builder $query, Model $model, string $column): string
    {
        $from = $query->getQuery()->from;

        if (is_string($from) && $from !== '' && ! str_contains($from, ' ')) {
            return $from.'.'.$column;
        }

        return $model->qualifyColumn($column);
    }

    /**
     * Sort a translatable attribute via a correlated subquery so withCount()
     * select clauses are not replaced by a translations join.
     */
    protected function applyTranslatedSorting(Builder $query, Model $model, string $column, string $direction): void
    {
        $relation = $model->translations();
        $translationModel = $relation->getRelated();
        $translationTable = $translationModel->getTable();
        $foreignKey = $relation->getForeignKeyName();

        $query->orderBy(
            $translationModel->newQuery()
                ->select($translationTable.'.'.$column)
                ->whereColumn(
                    $translationTable.'.'.$foreignKey,
                    $model->qualifyColumn($model->getKeyName())
                )
                ->where($translationTable.'.locale', app()->getLocale())
                ->limit(1),
            $direction
        );
    }

    /**
     * Permanent defence-in-depth layer for tenant-owned models.
     *
     * Stancl's global scope deliberately does nothing when tenancy is not
     * initialized. Repository reads therefore retain an explicit predicate,
     * sourced from the same canonical context, whenever a context is known.
     */
    protected function applyTenantPredicate(Builder $query): Builder
    {
        $uses = class_uses_recursive($this->model::class);
        $tenantId = app(TenantContextInterface::class)->id();

        if (! isset($uses[BelongsToCurrentTenant::class])) {
            return $query;
        }

        if ($tenantId !== null) {
            $query->where($this->model->qualifyColumn('tenant_id'), $tenantId);

            return $query;
        }

        if (Auth::guard('admin-api')->check()) {
            return app(CentralTenantService::class)->withoutTenancy(
                static fn (): Builder => $query
                    ->withoutTenancy()
                    ->withoutGlobalScope(ActiveScope::class),
                'Repository cross-tenant query: '.$this->model::class,
            );
        }

        // Stancl's scope is deliberately inert without initialized tenancy.
        // A missing context must therefore fail closed instead of widening to
        // every tenant when a console path or missed middleware reaches here.
        return $query->whereRaw('1 = 0');
    }

    /**
     * Eloquent may return an unsaved model when a creating listener vetoes an insert.
     *
     * @template T of Model
     *
     * @param  T  $record
     * @return T
     */
    protected function requireStored(Model $record): Model
    {
        if (! $record->exists) {
            throw new \RuntimeException('Required record insert was rejected.');
        }

        return $record;
    }

    /** Keep the selected model and its transaction lock. Never reselect it by ID alone. */
    protected function updateStoredModel(Model $record, array $changes): void
    {
        $type = $this->model();
        if (! $record instanceof $type || ! $record->exists || ! $record->update($changes)) {
            throw new \RuntimeException('Required record update was rejected.');
        }
    }
}
