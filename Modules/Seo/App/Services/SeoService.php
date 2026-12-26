<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Seo\App\Contracts\SeoMetaOverrideRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Seo\App\Services\Concerns\DerivesDefaultMeta;
use Modules\Seo\App\Support\StorefrontSeoUrls;

class SeoService implements SeoServiceInterface
{
    use DerivesDefaultMeta;

    public function __construct(
        protected readonly SeoRedirectRepositoryInterface $redirectRepository,
        protected readonly SeoMetaOverrideRepositoryInterface $metaRepository,
        protected readonly SeoRedirectService $redirects,
        protected readonly SeoStructuredDataServiceInterface $structuredData,
    ) {}

    public function createRedirect(array $data, int $tenantId): SeoRedirect
    {
        return $this->redirects->create($data, $tenantId);
    }

    public function updateRedirect(SeoRedirect $redirect, array $data): SeoRedirect
    {
        return $this->redirects->update($redirect, $data);
    }

    public function deleteRedirect(SeoRedirect $redirect): void
    {
        $this->redirects->bulk((int) $redirect->tenant_id, [(int) $redirect->id], 'delete');
    }

    public function listRedirects(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redirectRepository->listForTenant($tenantId, $filters, $perPage);
    }

    public function findRedirect(int $tenantId, int $redirectId): ?SeoRedirect
    {
        return $this->redirectRepository->findForTenant($tenantId, $redirectId);
    }

    public function listRedirectsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redirectRepository->listGlobal($filters, $perPage);
    }

    public function findRedirectGlobal(int $redirectId): ?SeoRedirect
    {
        return $this->redirectRepository->findGlobal($redirectId);
    }

    public function resolveRedirect(int $tenantId, string $path): ?SeoRedirect
    {
        return $this->redirects->resolve($tenantId, $path);
    }

    // ------------------------------------------------------------------
    // Meta (REQ-072-005)
    // ------------------------------------------------------------------

    public function updateMeta(SeoEntityType $entityType, int $entityId, int $tenantId, array $data, ?string $locale = null): SeoMetaOverride
    {
        $payload = [];
        foreach (SeoMetaOverride::OVERRIDABLE_FIELDS as $field) {
            $value = $data[$field] ?? null;
            $payload[$field] = is_string($value) && trim($value) === '' ? null : $value;
        }
        if ($payload['canonical_url'] !== null
            && StorefrontSeoUrls::canonical($payload['canonical_url'], app(StorefrontSeoUrls::class)->origin($tenantId)) === null) {
            throw new SeoValidationException(__('seo::app.errors.invalid-canonical'), 'invalid_canonical', [
                'canonical_url' => [__('seo::app.errors.invalid-canonical')],
            ]);
        }
        if ($payload['og_image'] !== null && ! SeoMetaOverride::validOgImage($payload['og_image'], $tenantId)) {
            throw new SeoValidationException(__('seo::app.errors.invalid-og-image'), 'invalid_og_image', [
                'og_image' => [__('seo::app.errors.invalid-og-image')],
            ]);
        }

        $override = DB::transaction(
            fn (): SeoMetaOverride => $this->metaRepository->upsert($tenantId, $entityType, $entityId, $payload, $locale ?? SeoMetaOverride::SHARED_LOCALE)
        );
        GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();

        return $override;
    }

    public function previewMeta(SeoEntityType $entityType, int $entityId, int $tenantId, string $locale): array
    {
        // Use one scoped product for the editor's localized defaults and JSON-LD.
        $defaults = null;
        $jsonLd = null;
        if ($entityType === SeoEntityType::PRODUCT) {
            $product = $this->metaRepository->findProductForMeta($tenantId, $entityId, withVariants: true);
            $defaults = $this->deriveFromProduct($product, $locale);
            if ($product !== null) {
                $jsonLd = $this->structuredData->forProductJsonLd($product, locale: $locale);
            }
        }

        return $this->getMeta($entityType, $entityId, $tenantId, $locale, $defaults, includePublicUrl: true) + [
            'entity_type' => $entityType->slug(),
            'entity_id' => $entityId,
            'json_ld' => $jsonLd,
        ];
    }

    public function getMeta(SeoEntityType $entityType, int $entityId, int $tenantId, ?string $locale = null, ?array $defaults = null, bool $includePublicUrl = false): array
    {
        $locale ??= app()->getLocale();
        $rows = $this->metaRepository->forEntity($tenantId, $entityType, $entityId);
        $shared = $rows->get(SeoMetaOverride::SHARED_LOCALE);
        $localized = $rows->get($locale);
        $meta = $defaults === null
            ? $this->deriveDefaultMeta($entityType, $entityId, $tenantId, $locale)
            : array_replace($this->buildBlock([]), $defaults);
        $origin = $includePublicUrl || $rows->contains(fn (SeoMetaOverride $row): bool => filled($row->canonical_url))
            ? app(StorefrontSeoUrls::class)->origin($tenantId) : null;
        if ($includePublicUrl) {
            $path = $meta['canonical_url'];
            $meta['public_url'] = $path !== null && $origin !== null
                && $this->metaRepository->publicEntityExists($entityType, $tenantId, $entityId)
                ? StorefrontSeoUrls::canonical($path, $origin) : null;
        }

        $overrides = [];
        foreach (SeoMetaOverride::OVERRIDABLE_FIELDS as $field) {
            $overrides[$field] = $localized?->getAttribute($field);
            foreach ([$localized, $shared] as $override) {
                $value = $override?->getAttribute($field);
                if ($value === null || (is_string($value) && trim($value) === '')) {
                    continue;
                }
                if ($field === 'canonical_url') {
                    $value = StorefrontSeoUrls::canonical($value, $origin);
                    if ($value === null) {
                        continue;
                    }
                }
                if ($field === 'og_image') {
                    $imageUrl = $override->og_image_url;
                    if ($imageUrl === null) {
                        continue;
                    }
                    $meta['og_image_url'] = $imageUrl;
                }
                $meta[$field] = $value;
                break;
            }
        }

        return array_replace($meta, [
            'override_id' => $localized?->id ?? $shared?->id,
            'locale' => $locale,
            'overrides' => $overrides,
            'locale_indexing' => collect(StorefrontSeoUrls::LOCALES)->mapWithKeys(function (string $language) use ($rows, $shared, $origin): array {
                $row = $rows->get($language);

                return [$language => [
                    'noindex' => $row?->noindex ?? $shared?->noindex ?? false,
                    'canonical_url' => StorefrontSeoUrls::canonical($row?->canonical_url, $origin)
                        ?? StorefrontSeoUrls::canonical($shared?->canonical_url, $origin),
                ]];
            })->all(),
        ]);
    }

    public function findMetaOverride(int $tenantId, SeoEntityType $entityType, int $entityId): ?SeoMetaOverride
    {
        return $this->metaRepository->findOverride($tenantId, $entityType, $entityId);
    }

    public function listMetaEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator
    {
        return $this->metaRepository->listEntities($type, $tenantId, $search, $perPage);
    }

    public function hasMetaEntity(SeoEntityType $type, int $entityId, int $tenantId): bool
    {
        return $this->metaRepository->entityExists($type, $tenantId, $entityId);
    }

    public function listMetaGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->metaRepository->listGlobal($filters, $perPage);
    }
}
