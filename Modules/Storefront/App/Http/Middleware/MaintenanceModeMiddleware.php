<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Middleware;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Cms\App\Support\StorefrontTenantResolver;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the public storefront surface during maintenance (REQ-073-003).
 *
 * When the resolved tenant's `storefront_settings.maintenance_mode` is on,
 * unauthenticated storefront requests get a 503 carrying the configured
 * `maintenance_message` (a sensible default when unset). The Tenant Admin's
 * own `tenant-api` and the Platform Admin's `admin-api` remain accessible so
 * the admin who enabled maintenance can still operate.
 *
 * `tenant_id` is resolved via the shared StorefrontTenantResolver (auth claim
 * -> host subdomain -> validated X-Tenant-Id header) — never from the body
 * (Constitution Principle I). An unresolvable tenant falls through to the
 * controller, which maps it to 404.
 */
class MaintenanceModeMiddleware
{
    use ApiResponseTrait;

    public function __construct(
        protected StorefrontTenantResolver $tenantResolver,
        protected StorefrontSettingsServiceInterface $settingsService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Tenant/Admin APIs are always accessible, even during maintenance.
        if (Auth::guard('tenant-api')->check() || Auth::guard('admin-api')->check()) {
            return $next($request);
        }

        $tenantId = $this->tenantResolver->resolve($request);

        // Unresolvable tenant is the controller's problem (404), not ours.
        if ($tenantId === null) {
            return $next($request);
        }

        try {
            $settings = $this->settingsService->get($tenantId);
        } catch (\Throwable) {
            // Settings unreadable — fail open, never block the storefront.
            return $next($request);
        }

        if (! (int) $settings->maintenance_mode) {
            return $next($request);
        }

        $message = $settings->maintenance_message
            ?: __('storefront::app.maintenance.default-message');

        return $this->errorResponse([], $message, Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
