<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Storefront\App\Contracts\StorefrontDesignRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignRevisionInterface;
use Modules\Storefront\App\Models\StorefrontDesign;
use Prettus\Repository\Eloquent\BaseRepository;

/** @property StorefrontDesign $model */
class StorefrontDesignRepository extends BaseRepository implements StorefrontDesignRepositoryInterface, StorefrontDesignRevisionInterface
{
    public function model(): string
    {
        return StorefrontDesign::class;
    }

    public function findForTenant(int $tenantId): ?StorefrontDesign
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->first();
    }

    public function advanceRevision(int $tenantId): void
    {
        $this->saveRevision($this->lockForTenant($tenantId), []);
    }

    public function lockForTenant(int $tenantId): StorefrontDesign
    {
        // Match legacy settings and banner writers before taking the shared design lock.
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
        $this->model->newQuery()->upsert([
            'tenant_id' => $tenantId,
            'revision' => 0,
            'draft' => '[]',
            'published' => '[]',
        ], ['tenant_id'], ['tenant_id']);

        return $this->model->newQuery()->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function saveRevision(StorefrontDesign $design, array $changes): void
    {
        if (! $design->update(['revision' => $design->revision + 1] + $changes)) {
            throw new \RuntimeException('StorefrontDesign write was rejected.');
        }
    }
}
