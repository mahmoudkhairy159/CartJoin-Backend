<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Illuminate\Contracts\Validation\Validator;
use Modules\Cms\App\Repositories\CmsPageRepository;

/**
 * Validate root and localized aliases against the same normalized tenant
 * namespace before the repository claims them under its database constraint.
 */
trait ValidatesCmsPageSlugs
{
    /**
     * Flag any path already reserved by another page of this tenant.
     *
     * @param  int|null  $ignoreId  The page being updated, excluded from the check.
     */
    protected function validateTranslatedSlugUniqueness(Validator $validator, ?int $ignoreId = null): void
    {
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return;
        }

        $fields = ['slug', ...array_map(fn (string $locale): string => $locale.'.slug', core()->getSupportedLanguagesKeys())];
        foreach ($fields as $field) {
            $slug = $this->input($field);
            if (! is_string($slug) || $slug === '') {
                continue;
            }

            if ($this->slugTakenByAnotherPage($tenantId, $slug, $ignoreId)) {
                $validator->errors()->add(
                    $field,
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
        return app(CmsPageRepository::class)->slugTakenForTenant($tenantId, $slug, $ignoreId);
    }
}
