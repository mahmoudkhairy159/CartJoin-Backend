<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Modules\Tenant\App\Models\Tenant;

/**
 * A tenant that is also the acting scope, for suites that drive services
 * directly instead of through HTTP.
 *
 * Without a request there is no InitializeCurrentTenant, so
 * BaseRepository::applyTenantPredicate() fails closed (`whereRaw('1 = 0')`)
 * and every write through updateOne()/deleteOne() silently matched nothing —
 * surfacing much later as "Failed to update <Model> [id]".
 */
trait ActsWithinTenantContext
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function tenantInContext(array $attributes = []): Tenant
    {
        $tenant = Tenant::factory()->create($attributes);

        $this->actWithinTenant($tenant);

        return $tenant;
    }

    protected function actWithinTenant(Tenant $tenant): void
    {
        app(TenantContextInterface::class)->initialize(
            $tenant,
            Surface::TENANT_ADMIN,
            Origin::UNIT_OF_WORK,
        );
    }
}
