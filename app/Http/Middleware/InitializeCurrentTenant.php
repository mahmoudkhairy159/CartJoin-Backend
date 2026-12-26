<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Services\Tenancy\TenantHostSelector;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class InitializeCurrentTenant
{
    public function __construct(
        private TenantContextInterface $context,
        private StorefrontTenantResolver $storefrontResolver,
        private TenantHostSelector $hostSelector,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $surface = $this->surface($request);

        if ($surface === Surface::PLATFORM_ADMIN || $this->isExplicitlyUnscoped($request) || $this->isUnauthenticatedAuthRoute($request)) {
            return $next($request);
        }

        // Scoped APIs, help pages and design assets still need a verified tenant
        // when the package switch bypasses legacy storefront initialization.
        if (! (bool) config('tenancy.enabled', false)
            && ! in_array($surface, [Surface::CUSTOMER, Surface::TENANT_ADMIN, Surface::VENDOR_ADMIN], true)
            && ! Str::is(['user-api.faqs.*', 'user-api.faq-categories.*', 'user-api.storefront.design.assets.show'], (string) $request->route()?->getName())) {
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
        if ($surface === Surface::CUSTOMER) {
            app(TenantCustomerServiceInterface::class)
                ->ensureRelationship(Auth::guard('user-api')->user());
        }

        return $next($request);
    }

    /** @return array{Tenant, Origin} */
    private function resolve(Request $request, Surface $surface): array
    {
        $routeName = $request->route()?->getName();

        return match ($surface) {
            Surface::TENANT_ADMIN => [
                $this->context->resolve($this->hostSelector->resolve($request, (int) Auth::guard('tenant-api')->user()?->tenant_id), $surface, $routeName),
                Origin::AUTH_CLAIM,
            ],
            Surface::VENDOR_ADMIN => [
                $this->context->resolve($this->hostSelector->resolve($request, (int) $request->attributes->get('vendor.tenant_id')), $surface, $routeName),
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
        return $this->storefrontResolver->resolveTenant($request);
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

    /**
     * A request to the Auth module made before any guard holds a session.
     *
     * There is nothing to resolve a tenant *from* on such a request — the
     * claim the tenant surface reads lives in a token that does not exist yet —
     * so the controller resolves the store itself, from the `X-Tenant-ID`
     * header or the request's subdomain.
     *
     * This used to key on the route *name* containing `.auth.`, which is a
     * convention the password-recovery routes do not follow: `login` is
     * `tenant-api.auth.login`, but its recovery siblings are
     * `tenant-api.forgot-password`, `tenant-api.forgot-password.resend-otp-code`,
     * `tenant-api.verify` and `tenant-api.reset`. They therefore reached
     * `resolve(0, …)` and answered **404 for every caller** — the whole
     * tenant-side password reset was unreachable whenever tenancy was enabled.
     * The customer routes happen to be named `user-api.users.auth.*` and the
     * vendor ones are covered by `isExplicitlyUnscoped()`, which is why only
     * this surface broke.
     *
     * Keying on the controller as well as the name fixes the class of route
     * rather than the four names, and stays additive: a route exempt under the
     * old naming test is exempt under this one too.
     */
    private function isUnauthenticatedAuthRoute(Request $request): bool
    {
        $name = (string) $request->route()?->getName();
        $controller = (string) $request->route()?->getActionName();

        if (! str_contains($name, '.auth.') && ! str_starts_with($controller, 'Modules\\Auth\\')) {
            return false;
        }

        // Authenticated Auth-module routes — `/change-password`,
        // `/auth/update-info`, `DELETE /auth/account` — stay scoped: by then a
        // token exists and the claim in it is the scope.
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
