<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Review\App\Models\ProductQuestion;

interface ProductQuestionRepositoryInterface
{
    public function create(array $data): ProductQuestion;

    public function update(array $data, $id): ProductQuestion;

    public function listPublishedForProduct(int $tenantId, int $productId, int $perPage = 15): LengthAwarePaginator;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function loadTenantDetail(ProductQuestion $question): ProductQuestion;

    public function loadDecisionReferences(ProductQuestion $question): ProductQuestion;

    public function findForTenant(int $tenantId, int $questionId): ?ProductQuestion;

    public function findForVendor(int $vendorId, int $tenantId, int $questionId): ?ProductQuestion;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
