<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Http\Request;
use Modules\Tenant\App\Models\Tenant;

/**
 * TENANCY-001 — TenantAdmin identity/email uniqueness is per-tenant, but
 * login/forgot/verify/reset previously resolved identity globally with no
 * tenant selector. This trait resolves a trusted pre-authentication tenant
 * workspace (mirrors `App\Services\Tenancy\StorefrontTenantResolver`'s
 * header/subdomain strategy) so every TenantAdmin auth lookup can be scoped
 * to that tenant — never to a request-body tenant id.
 */
trait ResolvesTenantAuthContext
{
    private function resolveTenantAuthContext(): Tenant
    {
        $request = request();
        $context = app(TenantContextInterface::class);
        $routeName = $request->route()?->getName();

        $headerTenantId = $this->strictHeaderTenantId($request);

        if ($headerTenantId !== null) {
            return $context->resolve($headerTenantId, Surface::TENANT_ADMIN, $routeName);
        }

        $subdomain = $this->subdomain($request);

        if ($subdomain === null) {
            throw new TenantNotResolvable;
        }

        $tenant = Tenant::withoutActiveScope()
            ->whereRaw('LOWER(code) = ?', [$subdomain])
            ->first();

        if (! $tenant instanceof Tenant) {
            throw new TenantNotResolvable;
        }

        return $context->resolve((int) $tenant->getKey(), Surface::TENANT_ADMIN, $routeName);
    }

    private function strictHeaderTenantId(Request $request): ?int
    {
        $raw = $request->header('X-Tenant-ID');

        if ($raw === null || $raw === '') {
            return null;
        }

        if (! is_string($raw) || ! ctype_digit($raw) || $raw !== trim($raw)) {
            throw new TenantNotResolvable;
        }

        $tenantId = (int) $raw;

        if ($tenantId < 1) {
            throw new TenantNotResolvable;
        }

        return $tenantId;
    }

    private function subdomain(Request $request): ?string
    {
        $labels = explode('.', mb_strtolower($request->getHost()));

        if (count($labels) < 3 || $labels[0] === '' || $labels[0] === 'www') {
            return null;
        }

        return $labels[0];
    }
}
