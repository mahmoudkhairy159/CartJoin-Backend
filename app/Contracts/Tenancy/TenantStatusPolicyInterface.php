<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use App\Enums\Tenancy\Surface;
use Modules\Tenant\App\Models\Tenant;

interface TenantStatusPolicyInterface
{
    public function allows(Tenant $tenant, Surface $surface, ?string $routeName = null): bool;
}
