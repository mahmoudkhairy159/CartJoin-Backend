<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;

/**
 * All tenant filtering for CMS pages lives here, so that adopting a global
 * tenant scope later is a change in one place (per CLAUDE.md's guidance on
 * centralising ad-hoc tenant filtering in the repository).
 */
class CmsPageRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CmsPage::class;
    }

    /**
     * CMS pages carry no file columns of their own — attachments live in
     * `cms_page_media`, so the base repository's default `image` mapping
     * must be disabled.
     */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * A published page of a given tenant, addressed by either its canonical
     * `cms_pages.slug` or any of its per-locale translated slugs.
     *
     * Returns null (→ 404 at the controller) for draft/archived pages and for
     * pages belonging to a different tenant — tenant existence is never
     * enumerable through this endpoint (Principle I).
     */
    public function getPublishedBySlug(int $tenantId, string $slug, array $with = []): ?CmsPage
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('status', CmsPageStatus::PUBLISHED->value)
            ->where(function ($query) use ($slug) {
                $query->where('slug', $slug)
                    ->orWhereHas('translations', fn ($q) => $q->where('slug', $slug));
            })
            ->with($with)
            ->first();
    }

    /**
     * Published pages of a tenant, ordered for storefront listing.
     */
    public function getPublishedForTenant(int $tenantId, array $with = []): Collection
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('status', CmsPageStatus::PUBLISHED->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with($with)
            ->get();
    }

    /**
     * Whether a canonical slug is already taken within a tenant.
     * `$ignoreId` lets an update exclude the record being edited.
     */
    public function slugExistsForTenant(int $tenantId, string $slug, ?int $ignoreId = null): bool
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    /**
     * Apply a lifecycle transition. `published_at` is stamped on the first
     * publish and preserved on later transitions so the original publication
     * date survives an archive/restore cycle.
     */
    public function applyStatus(int $id, CmsPageStatus $status): bool
    {
        $page = $this->model->newQuery()->findOrFail($id);

        $attributes = ['status' => $status->value];

        if ($status === CmsPageStatus::PUBLISHED && $page->published_at === null) {
            $attributes['published_at'] = now();
        }

        return (bool) $page->update($attributes);
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }
}
