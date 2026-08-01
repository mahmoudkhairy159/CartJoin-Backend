<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;

interface CmsPageServiceInterface extends BaseServiceInterface
{
    /**
     * Move a page through its lifecycle (REQ-043-001).
     *
     * @param  bool  $force  Platform moderation (REQ-043-005) bypasses the
     *                       tenant's normal transition rules.
     *
     * @throws \Exception When the transition is not allowed.
     */
    public function transitionStatus(int $id, CmsPageStatus $status, bool $force = false): bool;

    /**
     * Force a page out of `published` regardless of its current state —
     * the Platform Admin's moderation action (REQ-043-005).
     */
    public function moderateArchive(int $id): bool;

    /**
     * Published page of a tenant by canonical or translated slug, for the
     * guest storefront surface. Null when absent, unpublished, or owned by a
     * different tenant.
     */
    public function findPublishedBySlug(int $tenantId, string $slug): ?CmsPage;

    /**
     * All published pages of a tenant, ordered for storefront listing.
     */
    public function getPublishedForTenant(int $tenantId): Collection;
}
