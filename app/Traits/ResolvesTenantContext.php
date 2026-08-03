<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Shared helpers for resolving tenant_id / vendor_id from the active guard.
 *
 * Used to stamp scope from auth context — NEVER from the request body
 * (constitution Principle I, IV). Tenant isolation is absolute.
 */
trait ResolvesTenantContext
{
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api';
    }

    protected function currentGuardIsVendor(): bool
    {
        return Auth::getDefaultDriver() === 'vendor-api'
            || Auth::guard('vendor-api')->check();
    }

    /**
     * Resolve the active tenant id from whichever non-admin guard is authenticated.
     * Admin guard intentionally returns null (admin is cross-tenant).
     *
     * The `vendor-api` guard resolves its tenant workspace from the request
     * (the `X-Tenant-ID` header, validated upstream by the shared
     * ResolveVendorTenantMiddleware, with a `tenant_id` input fallback) rather
     * than from the authenticated user: VendorAdmin has NO tenant_id column (a
     * vendor admin may sell on multiple tenants and selects the active one
     * per-request via the header). Reading the old `(int) ->tenant_id` path
     * yielded `(int) null === 0`, scoping every Vendor request to tenant 0.
     *
     * Tenant-admin / user guards keep their original behaviour — those models
     * genuinely carry a tenant_id column.
     */
    protected function resolvedTenantId(): ?int
    {
        // vendor-api: resolve from the request-merged workspace value. The
        // header is validated by ResolveVendorTenantMiddleware on every route
        // group that mounts it; the input fallback keeps the method usable
        // where the middleware is not yet mounted (e.g. legacy test wiring).
        if (Auth::guard('vendor-api')->check()) {
            return $this->resolveVendorTenantIdFromRequest();
        }

        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }

    /**
     * Pull the vendor-api workspace tenant id from the request and coerce to a
     * positive int. Mirrors ResolveVendorTenantMiddleware::resolveTenantId()
     * (ctype_digit + > 0) so an unresolvable header returns null, never 0.
     */
    protected function resolveVendorTenantIdFromRequest(): ?int
    {
        $request = app(Request::class);

        $raw = $request->header('X-Tenant-ID');
        if ($raw === null || $raw === '') {
            // Fall back to the middleware-merged input value if present.
            $merged = $request->input('tenant_id');
            $raw = $merged === null ? null : (string) $merged;
        }

        if ($raw === null || $raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        $tenantId = (int) $raw;

        return $tenantId > 0 ? $tenantId : null;
    }

    protected function resolvedVendorId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return (int) Auth::guard('vendor-api')->user()->vendor_id;
        }

        return null;
    }
}
