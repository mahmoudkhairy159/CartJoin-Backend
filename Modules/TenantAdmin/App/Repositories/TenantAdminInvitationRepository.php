<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;

final class TenantAdminInvitationRepository extends CustomBaseRepository implements TenantAdminInvitationRepositoryInterface
{
    public function model(): string
    {
        return TenantAdminInvitation::class;
    }

    public function forTenant(int $tenantId): Builder
    {
        return TenantAdminInvitation::query()->where('tenant_id', $tenantId);
    }
}
