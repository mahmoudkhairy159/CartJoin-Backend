<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Http\Request;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Models\Tenant;

final readonly class TenantHostSelector
{
    public function __construct(private TenantDomainServiceInterface $domains) {}

    public function resolve(Request $request, ?int $actorTenantId = null, bool $legacyAuthDefault = false): int
    {
        $host = strtolower(rtrim($request->getHost(), '.'));
        $hostTenantId = $this->hostTenantId($host);
        $id = $this->headerId($request);
        $code = $request->header('X-Tenant-Code');
        if ($code !== null && (! is_string($code) || preg_match('/\A[a-zA-Z0-9_-]{1,255}\z/', $code) !== 1)) {
            throw new TenantNotResolvable;
        }

        // Public images are loaded without custom headers. Only their named,
        // numeric asset route may supply an additional store selector.
        $assetTenantId = $request->routeIs('user-api.storefront.design.assets.show')
            ? (int) $request->route('tenant')
            : null;

        $scopes = array_unique(array_filter([
            $assetTenantId,
            $hostTenantId,
            $id,
            $code === null ? null : $this->idForCode($code),
            $actorTenantId,
        ], static fn (?int $value): bool => $value !== null));

        if (count($scopes) === 1) {
            return reset($scopes);
        }

        $fallback = ((array) config('tenancy.tenant_auth_default_hosts'))[$host] ?? null;
        if ($scopes === [] && $legacyAuthDefault && is_string($fallback)) {
            return $this->idForCode($fallback);
        }

        throw new TenantNotResolvable;
    }

    private function hostTenantId(string $host): ?int
    {
        $mapping = ((array) config('tenancy.storefront_channel_hosts'))[$host] ?? null;
        if ($mapping !== null && filter_var($mapping, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
            return (int) $mapping;
        }
        if ($mapping !== null && is_string($mapping) && preg_match('/\A[a-zA-Z0-9_-]{1,255}\z/', $mapping) === 1) {
            return $this->idForCode($mapping);
        }

        if (in_array($host, (array) config('tenancy.central_http_hosts'), true)) {
            return null;
        }

        foreach ((array) config('tenancy.tenant_host_suffixes') as $suffix) {
            $suffix = strtolower(trim($suffix, '.'));
            if ($suffix === '' || ! str_ends_with($host, '.'.$suffix)) {
                continue;
            }

            $label = substr($host, 0, -strlen('.'.$suffix));
            if ($label === 'www' || preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $label) !== 1) {
                continue;
            }

            $aliases = (array) config('tenancy.storefront_subdomain_aliases');

            return $this->idForCode($aliases[$label] ?? $label);
        }

        return $this->domains->verifiedTenantId($host) ?? throw new TenantNotResolvable;
    }

    private function headerId(Request $request): ?int
    {
        $raw = $request->header('X-Tenant-ID');
        if ($raw === null) {
            return null;
        }

        if (! is_string($raw) || ! ctype_digit($raw) || filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new TenantNotResolvable;
        }

        return (int) $raw;
    }

    private function idForCode(string $code): int
    {
        $id = Tenant::withoutActiveScope()->whereRaw('LOWER(code) = ?', [strtolower($code)])->value('id');
        if ($id === null) {
            throw new TenantNotResolvable;
        }

        return (int) $id;
    }
}
