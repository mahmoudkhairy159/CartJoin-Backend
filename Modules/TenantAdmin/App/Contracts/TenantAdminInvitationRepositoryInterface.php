<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface TenantAdminInvitationRepositoryInterface
{
    public function forTenant(int $tenantId): Builder;
}
