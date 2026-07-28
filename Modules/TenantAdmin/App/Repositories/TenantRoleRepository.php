<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Models\TenantRole;

class TenantRoleRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantRole::class;
    }
}
