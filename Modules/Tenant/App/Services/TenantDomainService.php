<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Contracts\TenantDomainRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Enums\TenantDomainStatus;
use Modules\Tenant\App\Events\TenantCanonicalDomainChanged;
use Modules\Tenant\App\Models\TenantDomain;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class TenantDomainService implements TenantDomainServiceInterface
{
    public function __construct(private TenantDomainRepositoryInterface $domains, private TenantRepositoryInterface $tenants, private AuditLogServiceInterface $audit) {}

    public function verifiedTenantId(string $hostname): ?int
    {
        return $this->domains->verifiedTenantId($hostname);
    }

    public function canonicalUrl(int $tenantId): ?string
    {
        return $this->canonicalUrls([$tenantId])[$tenantId] ?? null;
    }

    public function canonicalUrls(array $tenantIds): array
    {
        return array_map(static fn (string $host): string => 'https://'.$host, $this->domains->primaryHosts($tenantIds));
    }

    public function list(int $tenantId): Collection
    {
        return $this->domains->listForTenant($tenantId);
    }

    public function claim(int $tenantId, string $hostname, TenantAdmin $actor): TenantDomain
    {
        $this->authorizeOwner($tenantId, $actor);
        $hostname = strtolower(rtrim($hostname, '.'));
        if (! $this->isAvailableHostname($hostname)) {
            throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.unavailable')]);
        }

        try {
            return DB::transaction(function () use ($tenantId, $hostname, $actor): TenantDomain {
                $this->lockForOwner($tenantId, $actor);
                $domain = $this->domains->lockClaim($tenantId, $hostname);
                if ($domain !== null && $domain->status !== TenantDomainStatus::REVOKED) {
                    return $domain;
                }

                $domain = $this->domains->saveDomain($tenantId, $domain, [
                    'hostname' => $hostname,
                    'status' => TenantDomainStatus::PENDING,
                    'verification_token' => Str::random(48),
                    'primary_tenant_id' => null,
                    'verified_hostname' => null,
                    'verified_at' => null,
                    'revoked_at' => null,
                ]);

                $this->record($domain, $actor, 'domain.claimed');

                return $domain;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.unavailable')]);
        }
    }

    public function verify(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain
    {
        $this->authorizeOwner($tenantId, $actor);
        $requested = $this->domains->findForTenant($tenantId, $domainId);
        if ($requested->status === TenantDomainStatus::VERIFIED) {
            return $requested;
        }
        if ($requested->status !== TenantDomainStatus::PENDING || ! $this->isAvailableHostname($requested->hostname)) {
            throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.unavailable')]);
        }

        // Only query the absolute TXT challenge name. No request is made to the customer host.
        $records = @dns_get_record($requested->txtName().'.', DNS_TXT) ?: [];
        if (! in_array($requested->txtValue(), array_column($records, 'txt'), true)) {
            throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.txt_not_found')]);
        }

        try {
            return DB::transaction(function () use ($tenantId, $domainId, $actor, $requested): TenantDomain {
                $this->lockForOwner($tenantId, $actor);
                $domain = $this->domains->findForTenant($tenantId, $domainId, lock: true);
                if ($domain->status !== TenantDomainStatus::PENDING || $domain->verification_token !== $requested->verification_token) {
                    throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.unavailable')]);
                }

                $this->domains->saveDomain($tenantId, $domain, ['status' => TenantDomainStatus::VERIFIED, 'verified_hostname' => $domain->hostname,
                    'verified_at' => now()]);
                $this->record($domain, $actor, 'domain.verified');

                return $domain;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.unavailable')]);
        }
    }

    public function setPrimary(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain
    {
        $this->authorizeOwner($tenantId, $actor);

        return DB::transaction(function () use ($tenantId, $domainId, $actor): TenantDomain {
            $this->lockForOwner($tenantId, $actor);
            $domain = $this->domains->findForTenant($tenantId, $domainId, lock: true);
            if ($domain->status !== TenantDomainStatus::VERIFIED) {
                throw ValidationException::withMessages(['hostname' => __('tenant::app.domains.txt_not_found')]);
            }
            if ($domain->primary_tenant_id === null) {
                $this->domains->clearPrimary($tenantId);
                $this->domains->saveDomain($tenantId, $domain, ['primary_tenant_id' => $tenantId]);
                $this->record($domain, $actor, 'domain.primary_changed');
                event(new TenantCanonicalDomainChanged($tenantId));
            }

            return $domain;
        }, 3);
    }

    public function revoke(int $tenantId, int $domainId, TenantAdmin $actor): TenantDomain
    {
        $this->authorizeOwner($tenantId, $actor);

        return DB::transaction(function () use ($tenantId, $domainId, $actor): TenantDomain {
            $this->lockForOwner($tenantId, $actor);
            $domain = $this->domains->findForTenant($tenantId, $domainId, lock: true);
            if ($domain->status !== TenantDomainStatus::REVOKED) {
                $wasPrimary = $domain->primary_tenant_id !== null;
                $this->domains->saveDomain($tenantId, $domain, ['status' => TenantDomainStatus::REVOKED, 'verified_hostname' => null, 'primary_tenant_id' => null, 'revoked_at' => now()]);
                $this->record($domain, $actor, 'domain.revoked');
                if ($wasPrimary) {
                    event(new TenantCanonicalDomainChanged($tenantId));
                }
            }

            return $domain;
        }, 3);
    }

    private function authorizeOwner(int $tenantId, TenantAdmin $actor): void
    {
        if ((int) $actor->tenant_id !== $tenantId || ! $actor->is_owner || ! $actor->is_active || $actor->blocked || $actor->deleted_by_user_at !== null) {
            throw new AuthorizationException;
        }
    }

    private function lockForOwner(int $tenantId, TenantAdmin $actor): void
    {
        $tenant = $this->tenants->lifecycleTenant($tenantId, lock: true);
        if ($tenant->lifecycleState() !== 'active' || ! $this->tenants->isActiveOwner($tenantId, (int) $actor->id)) {
            throw new AuthorizationException;
        }
    }

    private function isAvailableHostname(string $hostname): bool
    {
        if (strlen($hostname) > 230 || filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false || ! str_contains($hostname, '.')
            || filter_var($hostname, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        foreach ((array) config('tenancy.tenant_host_suffixes') as $suffix) {
            $suffix = strtolower(trim($suffix, '.'));
            if ($hostname === $suffix || str_ends_with($hostname, '.'.$suffix)) {
                return false;
            }
        }

        return ! in_array($hostname, (array) config('tenancy.central_http_hosts'), true)
            && ! array_key_exists($hostname, (array) config('tenancy.storefront_channel_hosts'));
    }

    private function record(TenantDomain $domain, TenantAdmin $actor, string $event): void
    {
        $this->audit->recordTransactional((int) $domain->tenant_id, $event, $domain, ['hostname' => $domain->hostname, 'status' => $domain->status->label()], $actor);
    }
}
