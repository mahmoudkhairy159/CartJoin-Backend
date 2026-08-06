<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;

class RecommendationExclusionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return RecommendationExclusion::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
