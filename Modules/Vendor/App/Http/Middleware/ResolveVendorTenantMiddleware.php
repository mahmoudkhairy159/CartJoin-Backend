<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Middleware;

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
 *   5. On success the resolved `tenant_id` is merged into the request once,
 *      so controllers/repos read `request()->input('tenant_id')` instead of
 *      re-querying per call (resolve-once-and-cache, per the `030`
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
            return $this->notFound();
        }

        // Already resolved earlier in this request (defense-in-depth for any
        // route that mounts the middleware twice) — trust the cached value.
        if ($request->attributes->has('vendor.tenant_id')) {
            return $next($request);
        }

        if (! $this->hasApprovedRelationship($vendorId, $tenantId)) {
            return $this->notFound();
        }

        // Resolve-once-and-cache: merge into the request so every downstream
        // controller/repository reads the same validated workspace value.
        $request->merge(['tenant_id' => $tenantId]);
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

        if ($raw === null || $raw === '') {
            return null;
        }

        if (! ctype_digit($raw)) {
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
        return DB::table('tenant_vendors')
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->exists();
    }

    /**
     * Anti-enumeration 404 — identical shape for "no relationship",
     * "pending/suspended/rejected relationship", "missing header", and
     * "invalid header value", so the caller cannot probe which applies.
     */
    protected function notFound(): Response
    {
        return response()->json([
            'success' => false,
            'message' => __('basemodule::app.route-not-found'),
            'statusCode' => 404,
        ], 404);
    }
}
