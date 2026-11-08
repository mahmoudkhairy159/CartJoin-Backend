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
     * Create a tenant redirect with chain-collapse + loop-prevention
     * (REQ-072-001).
     *
     * If `$toPath` is itself the `from_path` of an existing redirect, the new
     * redirect's `to_path` is collapsed to that existing redirect's ultimate
     * destination so the chain never exceeds one hop. Any existing redirect
     * whose `to_path` equals the new `from_path` is re-collapsed to point at
     * the new `to_path` (so introducing B→C when A→B exists also rewrites A→C).
     * A redirect whose resolved destination would loop back to its own
     * `from_path` is rejected.
     *
     * @param  array{from_path:string, to_path:string, type:SeoRedirectType, is_active?:bool}  $data
     *
     * @throws SeoValidationException on loop / duplicate from_path
     */
    public function createRedirect(array $data, int $tenantId): SeoRedirect;

    /**
     * Update a tenant-scoped redirect. Re-runs chain-collapse + loop checks.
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
     * Upsert an entity's SEO meta override (REQ-072-005). One row per
     * `(tenant_id, entity_type, entity_id)`.
     *
     * @param  array{title?:string, description?:string, keywords?:string, og_image?:string, canonical_url?:string, noindex?:bool}  $data
     */
    public function updateMeta(SeoEntityType $entityType, int $entityId, int $tenantId, array $data): SeoMetaOverride;

    /**
     * Return the complete SEO meta block for an entity (REQ-072-005): an
     * explicit override if present, otherwise sensible defaults derived from
     * the entity itself. Never returns null — the block is always complete.
     *
     * @return array{title:?string, description:?string, keywords:?string, canonical_url:?string, og_image:?string, noindex:bool, override_id:?int}
     */
    public function getMeta(SeoEntityType $entityType, int $entityId, int $tenantId): array;

    public function listMetaEntities(SeoEntityType $type, int $tenantId, string $search, int $perPage): LengthAwarePaginator;

    public function hasMetaEntity(SeoEntityType $type, int $entityId, int $tenantId): bool;

    /** Tenant-scoped single meta-override lookup, or null. */
    public function findMetaOverride(int $tenantId, SeoEntityType $entityType, int $entityId): ?SeoMetaOverride;

    /** Cross-tenant (platform-admin) paginated meta-override list. */
    public function listMetaGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
