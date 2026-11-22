<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Services\Tenancy\TenantHostSelector;
use Modules\Tenant\App\Models\Tenant;

trait ResolvesTenantAuthContext
{
    private function resolveTenantAuthContext(): Tenant
    {
        $request = request();

        return app(TenantContextInterface::class)->resolve(
            app(TenantHostSelector::class)->resolve($request, legacyAuthDefault: true),
            Surface::TENANT_ADMIN,
            $request->route()?->getName(),
        );
    }
}
