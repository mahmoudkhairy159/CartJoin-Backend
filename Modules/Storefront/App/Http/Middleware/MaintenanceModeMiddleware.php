<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Middleware;

use App\Services\Tenancy\StorefrontTenantResolver;
use Closure;
use Illuminate\Http\Request;
use Modules\Storefront\App\Services\StorefrontMaintenance;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the public storefront surface during maintenance (REQ-073-003).
 *
 * When the resolved tenant's `storefront_settings.maintenance_mode` is on,
 * public storefront requests get a 503 carrying the configured
 * `maintenance_message` (a sensible default when unset). The Tenant Admin's
 * own `tenant-api` and the Platform Admin's `admin-api` remain accessible so
 * the admin who enabled maintenance can still operate.
 *
 * `tenant_id` is resolved via the shared StorefrontTenantResolver (auth claim
 * -> host subdomain -> validated X-Tenant-Id header) — never from the body
 * (Constitution Principle I). An unresolvable tenant falls through to the
 * controller, which maps it to 404.
 */
final readonly class MaintenanceModeMiddleware
{
    public function __construct(
        private StorefrontTenantResolver $tenantResolver,
        private StorefrontMaintenance $maintenance,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->tenantResolver->resolve($request);
        if ($tenantId !== null) {
            $this->maintenance->assertAvailable($tenantId);
        }

        return $next($request);
    }
}
