<?php

namespace Modules\Tenant\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TenantServiceInterface extends BaseServiceInterface
{
    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    public function toggleIsActive(int $id): bool;

    
}
