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

    public function activePayloads(int $tenantId, int $limit = 100): array;

    /**
     * Invalidate a tenant's cached blocks — one key, or all of them.
     */
    public function clearContentBlockCache(int $tenantId, ?string $key = null): void;

    /**
     * Toggle the is_active flag of a content block.
     */
    public function toggleIsActive(int $id): bool;

    public function publish(int $id, int $expectedRevision): void;

    public function revisions(int $id): array;

    public function restoreRevision(int $id, int $revisionId, int $expectedRevision): void;

    public function validatePlacements(int $tenantId, array $placements): void;

    public function snapshotPlacements(int $tenantId, array $placements, bool $preview = false): array;

    public function resolvePlacements(int $tenantId, array $placements, bool $preview = false): array;

    public function journalPlacements(int $tenantId): array;

    public function setJournalPlacements(int $tenantId, array $placements): void;

    public function moderate(int $id, ?string $reason = null): void;

    public function release(int $id, ?string $reason = null): void;
}
