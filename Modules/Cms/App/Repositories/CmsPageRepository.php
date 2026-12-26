<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cms\App\Contracts\CmsPageRepositoryInterface;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageMedia;
use Modules\Cms\App\Models\CmsPageRevision;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Core\App\Models\UploadSession;

/**
 * Public page reads apply an explicit tenant and publication predicate
 * alongside the model's tenant scope.
 */
class CmsPageRepository extends CustomBaseRepository implements CmsPageRepositoryInterface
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
        $alias = $this->aliases($tenantId)->where('path_key', CmsPageSlug::key($slug))->first();
        $query = $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->published()
            ->with($with);

        if ($alias !== null) {
            return (bool) $alias->is_live ? $query->whereKey($alias->cms_page_id)->first() : null;
        }

        // Imports and starter fixtures can still create rows before reserving
        // aliases. Resolve old records in deterministic canonical-first order.
        $slug = CmsPageSlug::normalize($slug);
        $canonical = (clone $query)->whereRaw('LOWER(slug) = ?', [$slug])->orderBy('id')->first();

        return $canonical ?? $query->whereHas('translations', fn ($translations) => $translations->whereRaw('LOWER(slug) = ?', [$slug]))
            ->orderBy('id')->first();
    }

    /**
     * Published pages of a tenant, ordered for storefront listing.
     */
    public function getPublishedForTenant(int $tenantId, array $with = []): Collection
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->published()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with($with)
            ->get();
    }

    public function lockPage(int $id, array $with = []): CmsPage
    {
        return $this->applyTenantPredicate($this->model->newQuery())->with($with)->lockForUpdate()->findOrFail($id);
    }

    public function formerlyPublicAlias(int $tenantId, string $slug): ?object
    {
        return $this->aliases($tenantId)->where('path_key', CmsPageSlug::key($slug))
            ->where(fn (QueryBuilder $query) => $query->where('is_live', 1)->orWhere('is_historical', 1))
            ->first();
    }

    public function publishedById(int $tenantId, int $id, array $with = []): ?CmsPage
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->published()->with($with)->find($id);
    }

    public function previewById(int $tenantId, int $id, array $with = []): ?CmsPage
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->with($with)->find($id);
    }

    public function duePageIds(int $tenantId): array
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->orderBy('id')->limit(100)->pluck('id')->all();
    }

    public function reserveAliases(CmsPage $page, array $snapshot, bool $publish = false, bool $allowLegacyConflicts = false): void
    {
        $tenantId = (int) $page->tenant_id;
        $pageId = (int) $page->id;
        $owned = $this->aliases($tenantId)->where('cms_page_id', $pageId);
        $slugs = ['slug' => [$snapshot['slug'], null]];

        foreach ($snapshot['translations'] as $locale => $translation) {
            if (! empty($translation['slug'])) {
                $slugs[$locale.'.slug'] = [$translation['slug'], $locale];
            }
        }

        $keys = [];
        foreach ($slugs as $field => [$slug, $locale]) {
            $key = CmsPageSlug::key($slug);
            if (in_array($key, $keys, true)) {
                continue;
            }

            $alias = (clone $owned)->where('path_key', $key);
            if (! CmsPageSlug::valid($slug) || (! (clone $alias)->exists() && $this->legacySlugTaken($tenantId, $slug, $pageId))) {
                if ($allowLegacyConflicts) {
                    continue;
                }
                throw ValidationException::withMessages([$field => __('cms::app.cms-pages.slug-taken', ['slug' => $slug])]);
            }

            DB::table('cms_page_aliases')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'cms_page_id' => $pageId,
                'path_key' => $key,
                'slug' => $slug,
                'locale' => $locale,
            ]);

            if (! (clone $alias)->exists()) {
                if ($allowLegacyConflicts) {
                    continue;
                }
                throw ValidationException::withMessages([$field => __('cms::app.cms-pages.slug-taken', ['slug' => $slug])]);
            }

            $alias->update(['is_draft' => 1] + ($publish ? ['is_live' => 1, 'slug' => $slug, 'locale' => $locale] : []));
            $keys[] = $key;
        }

        $removed = (clone $owned)->whereNotIn('path_key', $keys);
        $removed->update(['is_draft' => 0]);
        if ($publish) {
            (clone $removed)->where('is_live', 1)->update(['is_live' => 0, 'is_historical' => 1]);
        }

        $removed->where('is_live', 0)->where('is_historical', 0)->delete();
    }

    public function slugTakenForTenant(int $tenantId, string $slug, ?int $ignoreId = null): bool
    {
        $owner = $this->aliases($tenantId)->where('path_key', CmsPageSlug::key($slug))->value('cms_page_id');

        return $owner !== null ? (int) $owner !== $ignoreId : $this->legacySlugTaken($tenantId, $slug, $ignoreId);
    }

    private function aliases(int $tenantId): QueryBuilder
    {
        return DB::table('cms_page_aliases')->where('tenant_id', $tenantId);
    }

    private function legacySlugTaken(int $tenantId, string $slug, ?int $ignoreId): bool
    {
        $slug = CmsPageSlug::normalize($slug);

        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '<>', $ignoreId))
            ->where(function ($query) use ($slug): void {
                $query->whereRaw('LOWER(slug) = ?', [$slug])
                    ->orWhereHas('translations', fn ($translations) => $translations->whereRaw('LOWER(slug) = ?', [$slug]));
            })->exists();
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    public function persist(CmsPage|CmsPageRevision|CmsPageMedia|UploadSession $record): void
    {
        if (! $record->save()) {
            throw new \RuntimeException('Required record was not persisted.');
        }
    }

    public function lockMediaUpload(CmsPage $page, ?Model $actor, string|int $id): ?UploadSession
    {
        return UploadSession::query()->where('tenant_id', $page->tenant_id)
            ->where('actor_id', $actor?->getKey())->where('actor_type', $actor?->getMorphClass())
            ->where('model', 'CmsPageMedia')->lockForUpdate()->find($id);
    }

    public function mediaExists(string $disk, string $path): bool
    {
        return CmsPageMedia::query()->where('disk', $disk)->where('path', $path)->exists();
    }

    public function createAttachment(CmsPage $page, array $values): CmsPageMedia
    {
        $media = $page->media()->make($values);
        $this->persist($media);

        return $media;
    }

    public function createRevision(CmsPage $page, array $values): CmsPageRevision
    {
        $revision = $page->revisions()->make($values);
        $this->persist($revision);

        return $revision;
    }

    public function baseline(CmsPage $page, array $snapshot): CmsPageRevision
    {
        $revision = $page->revisions()->firstOrCreate(['revision' => $page->revision], [
            'snapshot' => $snapshot,
            'created_by_id' => $page->created_by_id,
            'created_by_type' => $page->created_by_type,
        ]);
        if (! $revision->exists) {
            throw new \RuntimeException('CMS baseline revision could not be persisted.');
        }

        return $revision;
    }

    public function deleteDraft(CmsPage $page): void
    {
        if (! $page->delete()) {
            throw new \RuntimeException('CMS draft could not be deleted.');
        }
    }
}
