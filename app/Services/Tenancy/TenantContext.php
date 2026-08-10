<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Contracts\Tenancy\TenantStatusPolicyInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Modules\Tenant\App\Models\Tenant;
use Stancl\Tenancy\Tenancy;

final class TenantContext implements TenantContextInterface
{
    private ?Tenant $currentTenant = null;

    private ?Surface $currentSurface = null;

    private ?Origin $currentOrigin = null;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly TenantStatusPolicyInterface $statusPolicy,
    ) {}

    public function id(): ?int
    {
        return $this->currentTenant === null ? null : (int) $this->currentTenant->getKey();
    }

    public function tenant(): ?Tenant
    {
        return $this->currentTenant;
    }

    public function check(): bool
    {
        return $this->currentTenant !== null && $this->tenancy->initialized;
    }

    public function surface(): ?Surface
    {
        return $this->currentSurface;
    }

    public function initialize(Tenant $tenant, Surface $surface, Origin $origin): void
    {
        $this->tenancy->initialize($tenant);
        $this->observe($tenant, $surface, $origin);
    }

    public function observe(Tenant $tenant, Surface $surface, Origin $origin): void
    {
        $this->currentTenant = $tenant;
        $this->currentSurface = $surface;
        $this->currentOrigin = $origin;
    }

    public function end(): void
    {
        try {
            if ($this->tenancy->initialized) {
                $this->tenancy->end();
            }
        } finally {
            $this->currentTenant = null;
            $this->currentSurface = null;
            $this->currentOrigin = null;
        }
    }

    public function run(Tenant $tenant, Surface $surface, Origin $origin, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant;
        $previousSurface = $this->currentSurface;
        $previousOrigin = $this->currentOrigin;

        $this->initialize($tenant, $surface, $origin);

        try {
            return $callback($tenant);
        } finally {
            if ($previousTenant !== null && $previousSurface !== null && $previousOrigin !== null) {
                $this->initialize($previousTenant, $previousSurface, $previousOrigin);
            } else {
                $this->end();
            }
        }
    }

    public function central(callable $callback): mixed
    {
        $previousTenant = $this->currentTenant;
        $previousSurface = $this->currentSurface;
        $previousOrigin = $this->currentOrigin;

        $this->end();

        try {
            return $callback($previousTenant);
        } finally {
            if ($previousTenant !== null && $previousSurface !== null && $previousOrigin !== null) {
                $this->initialize($previousTenant, $previousSurface, $previousOrigin);
            }
        }
    }

    public function resolve(int $tenantId, Surface $surface, ?string $routeName = null): Tenant
    {
        if ($tenantId < 1) {
            throw new TenantNotResolvable;
        }

        if ($this->currentTenant !== null && (int) $this->currentTenant->getKey() === $tenantId) {
            $tenant = $this->currentTenant;
        } else {
            $tenant = Tenant::withoutActiveScope()->find($tenantId);
        }

        if (! $tenant instanceof Tenant || ! $this->statusPolicy->allows($tenant, $surface, $routeName)) {
            throw new TenantNotResolvable;
        }

        return $tenant;
    }
}
