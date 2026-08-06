<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\Tenant;

/**
 * Resolves the tenant context for the guest-accessible SEO public surface
 * (REQ-072-003): sitemap.xml / sitemap-{type}.xml / robots.txt.
 *
 * These endpoints must be readable without authentication, so the tenant
 * cannot come from a JWT claim alone. Resolution order, per the
 * constitution's "tenant_id MUST come from resolved context" rule:
 *
 *   1. Authenticated `user-api` / `tenant-api` claim, when a token is present.
 *   2. Request host, matched against a tenant `code` used as a subdomain
 *      (e.g. `acme.shop.test` → tenant with code `ACME`).
 *   3. Validated `X-Tenant-Id` header (or `tenant_id` query parameter).
 *
 * Every path is validated against an existing, active tenant, so a guest can
 * only ever select *some* real storefront — never inject an arbitrary id.
 * This resolver is read-only; writes resolve tenancy from the auth guard.
 *
 * NOTE: this mirrors the resolution strategy of
 * `Modules\Cms\App\Support\StorefrontTenantResolver` deliberately rather
 * than importing it — the SEO module's declared dependencies
 * (`documentation/modules/seo.md`) are Core, Tenant, Product, Category,
 * Brand, Storefront (NOT Cms), so coupling to the Cms module would break
 * the doc's own dependency contract. See specs/072-seo/research.md R4.
 *
 * There is no `tenants.domain` column today. When one lands, host resolution
 * becomes an additional lookup in resolveFromHost() and nothing else changes.
 */
class SeoTenantResolver
{
    /**
     * Resolve the SEO tenant id, or null when no tenant context exists.
     * Controllers MUST render 404 (never a global/default response) on null.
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
     * Returns null for hosts with fewer than 3 labels, and for `www`.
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
     * SEO surface must read as absent (404), not as a global/default sitemap.
     */
    protected function activeTenantId(?Tenant $tenant): ?int
    {
        if ($tenant === null || ! (int) $tenant->is_active) {
            return null;
        }

        return (int) $tenant->id;
    }
}
