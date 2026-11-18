<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Modules\Storefront\App\Models\StorefrontDesign;
use Prettus\Repository\Eloquent\BaseRepository;

/** @property StorefrontDesign $model */
class StorefrontDesignRepository extends BaseRepository
{
    public function model(): string
    {
        return StorefrontDesign::class;
    }

    public function findForTenant(int $tenantId): ?StorefrontDesign
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->first();
    }

    public function lockForTenant(int $tenantId): StorefrontDesign
    {
        // The unique tenant key serializes the first edit. Locking the row
        // then keeps revision checking and the mutation in one transaction.
        $this->model->newQuery()->upsert([
            'tenant_id' => $tenantId,
            'revision' => 0,
            'draft' => '[]',
            'published' => '[]',
        ], ['tenant_id'], ['tenant_id']);

        return $this->model->newQuery()->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
    }
}
