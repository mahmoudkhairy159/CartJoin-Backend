<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\StorefrontTenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

final readonly class InitializeCurrentTenant
{
    public function __construct(
        private TenantContextInterface $context,
        private StorefrontTenantResolver $storefrontResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $surface = $this->surface($request);

        if ($surface === Surface::PLATFORM_ADMIN || $this->isExplicitlyUnscoped($request) || $this->isUnauthenticatedAuthRoute($request)) {
            return $next($request);
        }

        // Emergency rollback is a true bypass. When enabled there is one
        // canonical path only: resolve, enforce policy, then initialize.
        if (! (bool) config('tenancy.enabled', false)) {
            return $next($request);
        }

        [$tenant, $origin] = $this->resolve($request, $surface);

        Log::withContext([
            'tenant_id' => (int) $tenant->getKey(),
            'guard' => $this->guardName($surface),
            'vendor_id' => Auth::guard('vendor-api')->user()?->vendor_id,
            'tenancy_mode' => 'enforce',
        ]);

        $this->context->initialize($tenant, $surface, $origin);

        return $next($request);
    }

    /** @return array{Tenant, Origin} */
    private function resolve(Request $request, Surface $surface): array
    {
        $routeName = $request->route()?->getName();

        return match ($surface) {
            Surface::TENANT_ADMIN => [
                $this->context->resolve((int) Auth::guard('tenant-api')->user()?->tenant_id, $surface, $routeName),
                Origin::AUTH_CLAIM,
            ],
            Surface::VENDOR_ADMIN => [
                $this->context->resolve((int) $request->attributes->get('vendor.tenant_id'), $surface, $routeName),
                Origin::APPROVED_WORKSPACE,
            ],
            Surface::CUSTOMER => [
                $this->resolveCustomerTenant($request, $routeName),
                Origin::AUTH_CLAIM,
            ],
            Surface::STOREFRONT_PUBLIC => [
                $this->storefrontResolver->resolveTenant($request),
                Origin::STOREFRONT_ADDRESS,
            ],
            default => throw new TenantNotResolvable,
        };
    }

    private function resolveCustomerTenant(Request $request, ?string $routeName): Tenant
    {
        $claimTenantId = (int) Auth::guard('user-api')->user()?->tenant_id;
        $header = $request->header('X-Tenant-ID');

        if ($header !== null && (! is_string($header) || ! ctype_digit($header) || (int) $header !== $claimTenantId)) {
            throw new TenantNotResolvable;
        }

        return $this->context->resolve($claimTenantId, Surface::CUSTOMER, $routeName);
    }

    private function surface(Request $request): Surface
    {
        $name = (string) $request->route()?->getName();

        if (str_starts_with($name, 'admin-api.')) {
            return Surface::PLATFORM_ADMIN;
        }

        if (str_starts_with($name, 'tenant-api.')) {
            return Surface::TENANT_ADMIN;
        }

        if (str_starts_with($name, 'vendor-api.')) {
            return Surface::VENDOR_ADMIN;
        }

        if (Auth::guard('user-api')->check()) {
            return Surface::CUSTOMER;
        }

        return Surface::STOREFRONT_PUBLIC;
    }

    private function isUnauthenticatedAuthRoute(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        if (! str_contains($name, '.auth.')) {
            return false;
        }

        return ! Auth::guard('tenant-api')->check()
            && ! Auth::guard('vendor-api')->check()
            && ! Auth::guard('user-api')->check();
    }

    private function isExplicitlyUnscoped(Request $request): bool
    {
        $name = (string) $request->route()?->getName();
        $controller = (string) $request->route()?->getActionName();

        if (str_starts_with($name, 'vendor-api.') && str_starts_with($controller, 'Modules\\Auth\\')) {
            return true;
        }

        foreach ((array) config('tenancy.unscoped_route_prefixes', []) as $prefix) {
            if (str_starts_with($name, (string) $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function guardName(Surface $surface): ?string
    {
        return match ($surface) {
            Surface::PLATFORM_ADMIN => 'admin-api',
            Surface::TENANT_ADMIN => 'tenant-api',
            Surface::VENDOR_ADMIN => 'vendor-api',
            Surface::CUSTOMER => 'user-api',
            default => null,
        };
    }
}
