<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cms\App\Models\ContentBlock;

class ContentBlockRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ContentBlock::class;
    }

    /** Content blocks hold text, never uploads. */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * An active content block of a tenant, addressed by its machine key
     * (REQ-043-002). Returns null for unknown/inactive keys so the caller
     * can answer 404.
     */
    public function getActiveByKey(int $tenantId, string $key, array $with = []): ?ContentBlock
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->where('is_active', 1)
            ->with($with)
            ->first();
    }

    /**
     * Every active block of a tenant — lets a storefront hydrate all its
     * blocks in one request instead of one call per key.
     */
    public function getActiveForTenant(int $tenantId, array $with = [])
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->orderBy('key')
            ->with($with)
            ->get();
    }

    /**
     * Whether a key is already used within a tenant (keys are unique per
     * tenant, never globally).
     */
    public function keyExistsForTenant(int $tenantId, string $key, ?int $ignoreId = null): bool
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }
}
