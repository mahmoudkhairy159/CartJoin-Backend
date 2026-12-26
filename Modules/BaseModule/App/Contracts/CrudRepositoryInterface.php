<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Operations used by BaseService and the shared export workflow.
 * Bind the domain contract in its module so the model and its scopes stay explicit.
 */
interface CrudRepositoryInterface
{
    /** @return class-string<Model> */
    public function model(): string;

    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = []): ?Model;

    public function createOne(array $data): Model|false;

    public function updateOne(array $data, int|string $id): bool;

    public function deleteOne(int|string $id): ?bool;

    public function countForExport(array $filters = []): int;
}
