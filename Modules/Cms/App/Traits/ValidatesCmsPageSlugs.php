<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\DB;

/**
 * Per-tenant uniqueness of translated page slugs, shared by the store and
 * update requests.
 *
 * `cms_page_translations` only carries a `(cms_page_id, locale, slug)` unique
 * index, which is per-page and therefore vacuous — a page has one row per
 * locale anyway. The spec's isolation rule is per *tenant*
 * (`specs/043-cms/spec.md`, "Tenant Isolation Rules"), and a database index
 * cannot express it: the translations table has no `tenant_id` to index on.
 *
 * Without this check two pages of one tenant could share a translated slug,
 * and CmsPageRepository::getPublishedBySlug() — which matches the canonical
 * slug OR any translated slug — would return whichever row the database
 * happened to order first, making the public URL non-deterministic.
 */
trait ValidatesCmsPageSlugs
{
    /**
     * Flag any translated slug already used by another page of this tenant,
     * as either that page's canonical slug or one of its translated slugs.
     *
     * @param  int|null  $ignoreId  The page being updated, excluded from the check.
     */
    protected function validateTranslatedSlugUniqueness(Validator $validator, ?int $ignoreId = null): void
    {
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return;
        }

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $translation = $this->input($locale);

            if (! is_array($translation) || empty($translation['slug'])) {
                continue;
            }

            $slug = (string) $translation['slug'];

            if ($this->slugTakenByAnotherPage($tenantId, $slug, $ignoreId)) {
                $validator->errors()->add(
                    "{$locale}.slug",
                    __('cms::app.cms-pages.slug-taken', ['slug' => $slug]),
                );
            }
        }
    }

    /**
     * Whether any other page of the tenant already answers to this slug.
     */
    protected function slugTakenByAnotherPage(int $tenantId, string $slug, ?int $ignoreId): bool
    {
        $canonical = DB::table('cms_pages')
            ->where('tenant_id', $tenantId)
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($canonical) {
            return true;
        }

        return DB::table('cms_page_translations')
            ->join('cms_pages', 'cms_pages.id', '=', 'cms_page_translations.cms_page_id')
            ->where('cms_pages.tenant_id', $tenantId)
            ->where('cms_page_translations.slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('cms_pages.id', '!=', $ignoreId))
            ->exists();
    }
}
