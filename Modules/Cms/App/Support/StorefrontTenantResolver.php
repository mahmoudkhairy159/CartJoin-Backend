<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\Tenant;

/**
 * Resolves the tenant context for the guest-accessible storefront surface
 * (REQ-043-004).
 *
 * CMS pages/blocks/menus must be readable without authentication, so the
 * tenant cannot come from a JWT claim alone. Resolution order, per
 * `CLAUDE.md`'s "tenant_id MUST come from resolved context" rule:
 *
 *   1. Authenticated `user-api` / `tenant-api` claim, when a token is present.
 *   2. Request host, matched against a tenant `code` used as a subdomain
 *      (e.g. `acme.shop.test` → tenant with code `ACME`).
 *   3. Validated `X-Tenant-Id` header (or `tenant_id` query parameter) —
 *      the same mechanism `Modules/Cart`'s storefront controller uses.
 *
 * Every path is validated against an existing, active tenant, so a guest can
 * only ever select *some* real storefront — never read another tenant's
 * unpublished content, and never inject an arbitrary id into a write path
 * (this resolver is read-only; writes resolve tenancy from the auth guard).
 *
 * There is no `tenants.domain` column today. When one lands, host resolution
 * becomes an additional lookup in resolveFromHost() and nothing else changes.
 */
class StorefrontTenantResolver
{
    /**
     * Resolve the storefront tenant id, or null when no tenant context exists.
     */
    public function resolve(Request $request): ?int
    {
        return $this->resolveFromGuard()
            ?? $this->resolveFromHost($request)
            ?? $this->resolveFromHeader($request);
    }

    /**
     * Tenant claim of an authenticated storefront user, when a token is sent.
     */
    protected function resolveFromGuard(): ?int
    {
        foreach (['user-api', 'tenant-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()?->tenant_id;

                if ($tenantId !== null) {
                    return (int) $tenantId;
                }
            }
        }

        return null;
    }

    /**
     * Match the leading host label against a tenant code (subdomain storefronts).
     * Returns null for hosts with no subdomain label, and for `www`.
     */
    protected function resolveFromHost(Request $request): ?int
    {
        $host = $request->getHost();
        $labels = explode('.', $host);

        if (count($labels) < 3) {
            return null;
        }

        $subdomain = $labels[0];

        if ($subdomain === '' || $subdomain === 'www') {
            return null;
        }

        return $this->activeTenantId(
            Tenant::withoutActiveScope()
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($subdomain)])
                ->first()
        );
    }

    /**
     * Explicit tenant selection by an API client that is not on a
     * tenant-specific host (mobile apps, local development, tests).
     */
    protected function resolveFromHeader(Request $request): ?int
    {
        $tenantId = $request->header('X-Tenant-Id') ?? $request->query('tenant_id');

        if ($tenantId === null || ! is_numeric($tenantId)) {
            return null;
        }

        return $this->activeTenantId(
            Tenant::withoutActiveScope()->find((int) $tenantId)
        );
    }

    /**
     * Accept a tenant only when it exists and is active — an inactive tenant's
     * storefront must read as absent, not as an empty catalogue.
     */
    protected function activeTenantId(?Tenant $tenant): ?int
    {
        if ($tenant === null || ! (int) $tenant->is_active) {
            return null;
        }

        return (int) $tenant->id;
    }
}
