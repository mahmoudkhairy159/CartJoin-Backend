<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Contracts\Tenancy\TenantStatusPolicyInterface;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\Tenant;

final readonly class StorefrontTenantResolver
{
    public function __construct(
        private TenantContextInterface $context,
        private TenantStatusPolicyInterface $statusPolicy,
    ) {}

    public function resolve(Request $request): ?int
    {
        try {
            return (int) $this->resolveTenant($request)->getKey();
        } catch (TenantNotResolvable) {
            return null;
        }
    }

    public function resolveTenant(Request $request): Tenant
    {
        // The public storefront routes are guard-free, so a tenant-admin or
        // vendor-admin token reaches them too. Their own `tenant_id` is the
        // only scope such a token can name, and without reading it the
        // request had no header and no subdomain to resolve from and
        // answered 404. Visibility stays the public one: the surface passed
        // to the status policy is still STOREFRONT_PUBLIC.
        foreach (Auth::guard('user-api')->check() ? [] : ['tenant-api', 'vendor-api'] as $guard) {
            if (! Auth::guard($guard)->check()) {
                continue;
            }

            $tenantId = Auth::guard($guard)->user()->tenant_id ?? null;

            if ($tenantId !== null) {
                return $this->context->resolve(
                    (int) $tenantId,
                    Surface::STOREFRONT_PUBLIC,
                    $request->route()?->getName(),
                );
            }
        }

        $routeName = $request->route()?->getName();
        $headerTenantId = $this->strictHeaderTenantId($request);
        $channelHosts = (array) config('tenancy.storefront_channel_hosts', []);
        $channelTenantId = $channelHosts[mb_strtolower($request->getHost())] ?? null;
        if (is_int($channelTenantId) && $channelTenantId > 0) {
            if ($headerTenantId !== null && $headerTenantId !== $channelTenantId) {
                throw new TenantNotResolvable;
            }

            return $this->context->resolve($channelTenantId,
                Auth::guard('user-api')->check() ? Surface::CUSTOMER : Surface::STOREFRONT_PUBLIC, $routeName);
        }
        $subdomain = $this->subdomain($request);
        if (in_array($subdomain, (array) config('tenancy.storefront_api_subdomains', ['api', 'app-cart-join']), true)) {
            $subdomain = null;
        }
        $effectiveSubdomain = $subdomain === null
            ? null
            : (string) config("tenancy.storefront_subdomain_aliases.{$subdomain}", $subdomain);

        if ($headerTenantId !== null) {
            $tenant = $this->context->resolve($headerTenantId, Auth::guard('user-api')->check() ? Surface::CUSTOMER : Surface::STOREFRONT_PUBLIC, $routeName);

            if ($effectiveSubdomain !== null && mb_strtolower((string) $tenant->code) !== mb_strtolower($effectiveSubdomain)) {
                throw new TenantNotResolvable;
            }

            return $tenant;
        }

        if ($effectiveSubdomain === null) {
            throw new TenantNotResolvable;
        }

        $tenant = Tenant::withoutActiveScope()
            ->whereRaw('LOWER(code) = ?', [$effectiveSubdomain])
            ->first();

        if (! $tenant instanceof Tenant || ! $this->statusPolicy->allows($tenant, Auth::guard('user-api')->check() ? Surface::CUSTOMER : Surface::STOREFRONT_PUBLIC, $routeName)) {
            throw new TenantNotResolvable;
        }

        return $tenant;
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
        $host = mb_strtolower($request->getHost());
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $labels = explode('.', $host);

        if (count($labels) < 3 || $labels[0] === '' || $labels[0] === 'www') {
            return null;
        }

        return $labels[0];
    }
}
