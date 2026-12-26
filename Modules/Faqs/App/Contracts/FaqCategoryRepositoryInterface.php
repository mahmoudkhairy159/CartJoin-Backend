<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Faqs\App\Models\FaqCategory;

interface FaqCategoryRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model;

    public function lockForWrite(int $id, ?int $tenantId): FaqCategory;

    public function generalForTenant(int $tenantId): FaqCategory;

    public function publicQuery(int $tenantId, array $filters = []): Builder;

    public function isReferenced(int $categoryId): bool;

    public function setPublication(FaqCategory $record, array $changes): void;
}
