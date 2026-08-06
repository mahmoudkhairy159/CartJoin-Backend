<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\RecommendationEngine\App\Models\ProductRelation;

class ProductRelationRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductRelation::class;
    }

    /**
     * No file uploads on this entity.
     */
    protected function fileFields(): array
    {
        return [];
    }
}
