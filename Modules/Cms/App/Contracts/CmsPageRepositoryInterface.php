<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageMedia;
use Modules\Cms\App\Models\CmsPageRevision;
use Modules\Core\App\Models\UploadSession;

interface CmsPageRepositoryInterface extends CrudRepositoryInterface
{
    public function getPublishedBySlug(int $tenantId, string $slug, array $with = []): ?CmsPage;

    public function getPublishedForTenant(int $tenantId, array $with = []): Collection;

    public function lockPage(int $id, array $with = []): CmsPage;

    public function formerlyPublicAlias(int $tenantId, string $slug): ?object;

    public function publishedById(int $tenantId, int $id, array $with = []): ?CmsPage;

    public function previewById(int $tenantId, int $id, array $with = []): ?CmsPage;

    public function duePageIds(int $tenantId): array;

    public function reserveAliases(CmsPage $page, array $snapshot, bool $publish = false, bool $allowLegacyConflicts = false): void;

    public function persist(CmsPage|CmsPageRevision|CmsPageMedia|UploadSession $record): void;

    public function lockMediaUpload(CmsPage $page, ?Model $actor, string|int $id): ?UploadSession;

    public function mediaExists(string $disk, string $path): bool;

    public function createAttachment(CmsPage $page, array $values): CmsPageMedia;

    public function createRevision(CmsPage $page, array $values): CmsPageRevision;

    public function baseline(CmsPage $page, array $snapshot): CmsPageRevision;

    public function deleteDraft(CmsPage $page): void;
}
