<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Middleware;

use App\Exceptions\Tenancy\TenantNotResolvable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves + caches the vendor-portal active tenant workspace once per request.
 *
 * Constitution Principle IV (Layered Guards and RBAC) is NON-NEGOTIABLE here:
 * every `vendor-api` request MUST be dual-scoped — `vendor_id = auth.vendor_id`
 * AND `tenant_id = current tenant workspace` — with the tenant↔vendor link
 * `approved` in `tenant_vendors`. Before this middleware existed, vendor-portal
 * endpoints resolved only `vendor_id` from the JWT and never validated the
 * second dimension.
 *
 * Flow (mirrors `app/Traits/ResolvesTenantContext`'s request-merge shape,
 * extended with the approval check vendor scoping requires):
 *   1. `vendor_id` comes from the authenticated vendor admin (JWT), never body.
 *   2. `tenant_id` comes from the `X-Tenant-ID` header, never body.
 *   3. A single query validates a `tenant_vendors` row exists for the
 *      `(vendor_id, tenant_id)` pair with `status = approved`.
 *   4. On miss/invalid/non-approved the request is rejected with **404, not
 *      403** (anti-enumeration: "no relationship", "pending", and "rejected"
 *      are indistinguishable from the caller's perspective).
 *   5. On success the resolved `tenant_id` is stored as a request attribute;
 *      canonical `TenantContext` is initialized immediately afterwards
 *      (resolve-once-and-cache, per the `030`
 *      Clarifications — the relationship cannot change mid-request).
 */
class ResolveVendorTenantMiddleware
{
    protected const TENANT_HEADER = 'X-Tenant-ID';

    public function handle(Request $request, Closure $next): Response
    {
        $vendorAdmin = Auth::guard('vendor-api')->user();

        // No authenticated vendor admin — this middleware is mounted on the
        // route group and therefore runs *before* each controller's
        // constructor-bound `auth:vendor-api` middleware, so a missing/invalid
        // JWT reaches here first. Defer to `auth:vendor-api`'s 401 rather than
        // asserting a tenant workspace for an unauthenticated caller.
        if (! $vendorAdmin) {
            return $next($request);
        }

        $vendorId = (int) $vendorAdmin->vendor_id;

        // `tenant_id` from the validated workspace header, NEVER the body.
        $tenantId = $this->resolveTenantId($request);

        // Missing/invalid header → 404 (anti-enumeration, same shape as a
        // non-approved relationship).
        if ($tenantId === null) {
            throw new TenantNotResolvable;
        }

        // Already resolved earlier in this request (defense-in-depth for any
        // route that mounts the middleware twice) — trust the cached value.
        if ($request->attributes->has('vendor.tenant_id')) {
            return $next($request);
        }

        if (! $this->hasApprovedRelationship($vendorId, $tenantId)) {
            throw new TenantNotResolvable;
        }

        // Resolve-once-and-cache without mutating request input.
        $request->attributes->set('vendor.tenant_id', $tenantId);

        return $next($request);
    }

    /**
     * Pull the workspace tenant id from the `X-Tenant-ID` header and coerce to
     * a positive int. Returns null for a missing/non-numeric/invalid value.
     */
    protected function resolveTenantId(Request $request): ?int
    {
        $raw = $request->header(self::TENANT_HEADER);

        if (! is_string($raw) || $raw === '' || $raw !== trim($raw) || ! ctype_digit($raw)) {
            return null;
        }

        $tenantId = (int) $raw;

        return $tenantId > 0 ? $tenantId : null;
    }

    /**
     * Whether an `approved` `tenant_vendors` row exists for the exact
     * `(vendor_id, tenant_id)` pair. A single existence query — the composite
     * unique index `(tenant_id, vendor_id)` + the `(tenant_id, status)` index
     * make this cheap, and it is run exactly once per request.
     */
    protected function hasApprovedRelationship(int $vendorId, int $tenantId): bool
    {
        return DB::table('tenant_vendors as link')
            ->join('vendors', 'vendors.id', '=', 'link.vendor_id')
            ->where('link.vendor_id', $vendorId)
            ->where('link.tenant_id', $tenantId)
            ->where('link.status', TenantVendorStatus::APPROVED->value)
            ->where('vendors.is_active', 1)
            ->exists();
    }
}
