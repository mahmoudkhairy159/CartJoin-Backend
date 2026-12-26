<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Models\ProductRelation;

interface ProductRelationRepositoryInterface extends CrudRepositoryInterface
{
    public function scores(int $tenantId, int $productId, ProductRelationType $type, int $buffer, ?RecommendationPlacement $placement = null): Collection;

    public function savePin(int $tenantId, int $productId, int $relatedProductId, ?RecommendationPlacement $placement, int $sortOrder): ProductRelation;

    public function removePin(int $tenantId, int $productId, int $relatedProductId, ?RecommendationPlacement $placement): void;

    public function listPins(int $tenantId, int $perPage): LengthAwarePaginator;
}
