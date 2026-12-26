<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Contracts\ProductQuestionRepositoryInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Filters\VendorProductQuestionFilter;
use Modules\Review\App\Models\ProductQuestion;

class ProductQuestionRepository extends CustomBaseRepository implements ProductQuestionRepositoryInterface
{
    public function model(): string
    {
        return ProductQuestion::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ProductQuestion
    {
        return parent::createOne($data);
    }

    public function update(array $data, $id): ProductQuestion
    {
        return parent::updateOne($data, (int) $id);
    }

    /**
     * Published questions + answers for a product (public storefront).
     */
    public function listPublishedForProduct(int $tenantId, int $productId, int $perPage = 15): LengthAwarePaginator
    {
        return ProductQuestion::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', ProductQuestionStatus::PUBLISHED)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return ProductQuestion::where('tenant_id', $tenantId)
            ->with(['product.translations', 'user:id,name'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function loadTenantDetail(ProductQuestion $question): ProductQuestion
    {
        return $question->load('answers');
    }

    public function loadDecisionReferences(ProductQuestion $question): ProductQuestion
    {
        return $question->loadMissing(['product.translations', 'user:id,name']);
    }

    public function findForTenant(int $tenantId, int $questionId): ?ProductQuestion
    {
        return ProductQuestion::where('id', $questionId)
            ->where('tenant_id', $tenantId)
            ->with(['product.translations', 'user:id,name'])
            ->first();
    }

    /**
     * Vendor ownership: product_questions → products, matched on
     * products.vendor_id (so a vendor can answer only on their own products).
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return ProductQuestion::where('tenant_id', $tenantId)
            ->whereIn('id', function ($query) use ($vendorId, $tenantId): void {
                $query->select('product_questions.id')
                    ->from('product_questions')
                    ->join('products', 'products.id', '=', 'product_questions.product_id')
                    ->where('products.vendor_id', $vendorId)
                    ->where('products.tenant_id', $tenantId)
                    ->where('product_questions.tenant_id', $tenantId);
            });
    }

    public function findForVendor(int $vendorId, int $tenantId, int $questionId): ?ProductQuestion
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with(['answers', 'product'])
            ->where('id', $questionId)
            ->first();
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            // Load answer state and translated product names for the whole page.
            ->with(['answers', 'product.translations'])
            ->filter(Arr::only($filters, ['search', 'status', 'productId', 'hasAnswer']), VendorProductQuestionFilter::class)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }
}
