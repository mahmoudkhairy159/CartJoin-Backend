<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\Attribute;

class AttributeRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Attribute::class;
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }
}
