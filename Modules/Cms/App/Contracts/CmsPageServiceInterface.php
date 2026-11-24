<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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
    public function transitionStatus(int $id, CmsPageStatus $status, bool $force = false, ?int $revision = null): bool;

    /**
     * Force a page out of `published` regardless of its current state —
     * the Platform Admin's moderation action (REQ-043-005).
     */
    public function moderateArchive(int $id, ?string $reason = null): bool;

    public function releaseModeration(int $id, ?string $reason = null): void;

    public function revisions(int $id): array;

    public function restoreRevision(int $id, int $version, ?int $expected): CmsPage;

    public function preview(int $id): CmsPage;

    public function createPreviewLink(int $id, ?int $expected): array;

    public function resolvePreview(int $tenantId, string $token): ?CmsPage;

    public function schedule(int $id, Carbon $at, ?int $expected): CmsPage;

    public function cancelSchedule(int $id, ?int $expected): CmsPage;

    public function publishDue(int $tenantId): void;

    public function attachMedia(int $id, ?UploadedFile $file, array $data): CmsPage;

    public function changeMedia(int $id, int $mediaId, array $data, bool $remove = false): CmsPage;

    public function resolveRedirect(int $tenantId, string $slug): ?array;

    /** Published slug history, or 410 for a known page that has been retired. */
    public function resolveRedirectHistory(int $tenantId, string $slug, ?string $locale = null): ?array;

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
