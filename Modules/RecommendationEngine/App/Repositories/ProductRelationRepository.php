<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\RecommendationEngine\App\Contracts\ProductRelationRepositoryInterface;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Models\ProductRelation;

class ProductRelationRepository extends CustomBaseRepository implements ProductRelationRepositoryInterface
{
    public function model(): string
    {
        return ProductRelation::class;
    }

    public function scores(int $tenantId, int $productId, ProductRelationType $type, int $buffer, ?RecommendationPlacement $placement = null): Collection
    {
        $rows = $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('product_id', $productId)->where('type', $type);

        if ($type === ProductRelationType::CURATED) {
            if ($placement !== null) {
                $rows->where(fn ($query) => $query->where('placement', $placement->value)->orWhereNull('placement'));
            }
            $rows->orderBy('sort_order');
        }

        return $rows->orderByDesc('score')->orderBy('related_product_id')->limit($buffer)
            ->pluck('score', 'related_product_id');
    }

    public function savePin(int $tenantId, int $productId, int $relatedProductId, ?RecommendationPlacement $placement, int $sortOrder): ProductRelation
    {
        return ProductRelation::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'related_product_id' => $relatedProductId,
                'type' => ProductRelationType::CURATED,
            ],
            [
                'placement' => $placement?->value,
                'sort_order' => $sortOrder,
                'score' => 1.0,
            ],
        );
    }

    public function removePin(int $tenantId, int $productId, int $relatedProductId, ?RecommendationPlacement $placement): void
    {
        ProductRelation::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('related_product_id', $relatedProductId)
            ->where('type', ProductRelationType::CURATED)
            ->when($placement, fn ($q) => $q->where('placement', $placement->value))
            ->delete();
    }

    public function listPins(int $tenantId, int $perPage): LengthAwarePaginator
    {
        $inTenant = fn ($product) => $product->where('products.tenant_id', $tenantId);

        return ProductRelation::query()->where('tenant_id', $tenantId)->where('type', ProductRelationType::CURATED)
            ->whereHas('product', $inTenant)->whereHas('relatedProduct', $inTenant)
            ->with(['product' => fn ($product) => $inTenant($product)->with('translations'),
                'relatedProduct' => fn ($product) => $inTenant($product)->with('translations')])
            ->orderBy('sort_order')->orderBy('id')->paginate(ApiPagination::limit($perPage));
    }
}
