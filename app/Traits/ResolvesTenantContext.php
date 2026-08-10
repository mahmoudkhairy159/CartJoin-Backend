<?php

declare(strict_types=1);

namespace App\Traits;

use App\Contracts\Tenancy\TenantContextInterface;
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

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    protected function resolvedVendorId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return (int) Auth::guard('vendor-api')->user()->vendor_id;
        }

        return null;
    }
}
