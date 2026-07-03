<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\AttributeGroup;

class AttributeGroupRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return AttributeGroup::class;
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }
}
