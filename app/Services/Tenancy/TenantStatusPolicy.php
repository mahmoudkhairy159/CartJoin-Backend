<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Contracts\Tenancy\TenantStatusPolicyInterface;
use App\Enums\Tenancy\Surface;
use Modules\Tenant\App\Models\Tenant;

final readonly class TenantStatusPolicy implements TenantStatusPolicyInterface
{
    public function __construct(private SuspendedTenantAllowlist $allowlist) {}

    public function allows(Tenant $tenant, Surface $surface, ?string $routeName = null): bool
    {
        if ($surface === Surface::PLATFORM_ADMIN) {
            return true;
        }

        if ($tenant->archived_at !== null) {
            return false;
        }

        if ($tenant->awaitsLaunch() && in_array($surface, [Surface::CUSTOMER, Surface::STOREFRONT_PUBLIC], true)) {
            return false;
        }

        if ((int) $tenant->is_active === 1) {
            return true;
        }

        return $surface === Surface::TENANT_ADMIN && $this->allowlist->contains($routeName);
    }
}
