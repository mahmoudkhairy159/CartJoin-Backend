<?php

declare(strict_types=1);

namespace Modules\Seo\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Seo\App\Models\SeoRedirect;

/**
 * Every tenant scoping rule for redirects lives here, so adopting a global
 * tenant scope later is a change to this file rather than a hunt through
 * controllers (per the constitution's tenant-isolation guidance).
 */
class SeoRedirectRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return SeoRedirect::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): SeoRedirect
    {
        return parent::createOne($data);
    }

    /**
     * `$id` is intentionally untyped — BaseRepository::update(array, $id)
     * declares it untyped and PHP forbids a child adding a type a concrete
     * parent left off.
     */
    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: SeoRedirect` raised
     * "Return value must be of type SeoRedirect, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): SeoRedirect
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update SeoRedirect ['.$id.'].');
        }

        return SeoRedirect::findOrFail((int) $id);
    }

    /**
     * The active redirect for a (tenant, path), or null. Used by the redirect
     * middleware (REQ-072-004). `is_active = 1` only.
     */
    public function findActiveByPath(int $tenantId, string $path): ?SeoRedirect
    {
        return SeoRedirect::where('tenant_id', $tenantId)
            ->where('from_path', $path)
            ->where('is_active', 1)
            ->first();
    }

    /** Any redirect (active or not) for a (tenant, path), or null. */
    public function findByFromPath(int $tenantId, string $path): ?SeoRedirect
    {
        return SeoRedirect::where('tenant_id', $tenantId)
            ->where('from_path', $path)
            ->first();
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SeoRedirect::where('tenant_id', $tenantId)
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForTenant(int $tenantId, int $redirectId): ?SeoRedirect
    {
        return SeoRedirect::where('id', $redirectId)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    /**
     * Platform-admin surface only — deliberately unscoped by tenant.
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SeoRedirect::filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Platform-admin single-redirect lookup (cross-tenant).
     */
    public function findGlobal(int $redirectId): ?SeoRedirect
    {
        return SeoRedirect::where('id', $redirectId)->first();
    }

    /**
     * All redirects whose `to_path` matches the given path within a tenant —
     * used by chain collapse to find existing redirects that point at a newly
     * introduced path and re-collapse them.
     */
    public function findPointingAt(int $tenantId, string $path): iterable
    {
        return SeoRedirect::where('tenant_id', $tenantId)
            ->where('to_path', $path)
            ->get();
    }
}
