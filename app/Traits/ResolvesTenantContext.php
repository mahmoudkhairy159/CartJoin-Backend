<?php

declare(strict_types=1);

namespace App\Traits;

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
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'vendor-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }

    protected function resolvedVendorId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return (int) Auth::guard('vendor-api')->user()->vendor_id;
        }

        return null;
    }
}
