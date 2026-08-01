<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Cms\App\Models\ContentBlock;

interface ContentBlockServiceInterface extends BaseServiceInterface
{
    /**
     * Active content block of a tenant by machine key (REQ-043-002).
     * Served from cache; null when the key is unknown or inactive.
     */
    public function findActiveByKey(int $tenantId, string $key): ?ContentBlock;

    /**
     * Every active block of a tenant, keyed for a one-shot storefront hydrate.
     */
    public function getActiveForTenant(int $tenantId): Collection;

    /**
     * Invalidate a tenant's cached blocks — one key, or all of them.
     */
    public function clearContentBlockCache(int $tenantId, ?string $key = null): void;

    /**
     * Toggle the is_active flag of a content block.
     */
    public function toggleIsActive(int $id): bool;
}
