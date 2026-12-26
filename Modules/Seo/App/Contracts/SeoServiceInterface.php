<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Seo\App\Models\SeoRedirect;

interface SeoServiceInterface
{
    /**
     * Create a tenant rule under the tenant write lock. The original target is
     * retained, loops are rejected, and permanent downstream hops are flattened.
     *
     * @param  array{from_path:string, to_path:string, type:SeoRedirectType, is_active?:bool}  $data
     *
     * @throws SeoValidationException on loop / duplicate from_path
     */
    public function createRedirect(array $data, int $tenantId): SeoRedirect;

    /**
     * Update a tenant-scoped redirect and re-evaluate the active graph.
     *
     * @param  array{from_path?:string, to_path?:string, type?:SeoRedirectType, is_active?:bool}  $data
     *
     * @throws SeoValidationException on loop / duplicate from_path
     */
    public function updateRedirect(SeoRedirect $redirect, array $data): SeoRedirect;

    /** Delete a tenant-scoped redirect. */
    public function deleteRedirect(SeoRedirect $redirect): void;

    /** Paginated, filtered tenant-scoped redirect list. */
    public function listRedirects(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /** Tenant-scoped single redirect lookup, or null (controller renders 404). */
    public function findRedirect(int $tenantId, int $redirectId): ?SeoRedirect;

    /** Cross-tenant (platform-admin) paginated, filtered redirect list. */
    public function listRedirectsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /** Cross-tenant (platform-admin) single-redirect lookup, or null. */
    public function findRedirectGlobal(int $redirectId): ?SeoRedirect;

    /**
     * Resolve the active redirect for a path within a tenant (used by the
     * redirect middleware, REQ-072-004). Returns null when there is no active
     * redirect for the path.
     */
    public function resolveRedirect(int $tenantId, string $path): ?SeoRedirect;

    /**
     * Replace a locale's overrides. A null locale addresses the legacy shared
     * override, and null values inherit from the lower-priority layers.
     */
    public function updateMeta(SeoEntityType $entityType, int $entityId, int $tenantId, array $data, ?string $locale = null): SeoMetaOverride;

    /**
     * Resolve each field from the localized row, shared row and entity defaults.
     * A caller with published content already loaded can supply its defaults.
     */
    public function getMeta(SeoEntityType $entityType, int $entityId, int $tenantId, ?string $locale = null, ?array $defaults = null, bool $includePublicUrl = false): array;

    /** @return array<string, mixed> */
    public function previewMeta(SeoEntityType $entityType, int $entityId, int $tenantId, string $locale): array;

    public function listMetaEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator;

    public function hasMetaEntity(SeoEntityType $type, int $entityId, int $tenantId): bool;

    /** Tenant-scoped single meta-override lookup, or null. */
    public function findMetaOverride(int $tenantId, SeoEntityType $entityType, int $entityId): ?SeoMetaOverride;

    /** Cross-tenant (platform-admin) paginated meta-override list. */
    public function listMetaGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
