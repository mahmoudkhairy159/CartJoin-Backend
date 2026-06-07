<?php

namespace Modules\Tenant\App\Repositories;

use Modules\Tenant\App\Models\TenantOwner;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantOwnerRepository extends BaseRepository
{
    public function model()
    {
        return TenantOwner::class;
    }
}
