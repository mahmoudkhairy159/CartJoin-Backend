<?php

namespace Modules\Tenant\App\Contracts;

use App\Contracts\BaseServiceInterface;
use Illuminate\Http\UploadedFile;

interface TenantServiceInterface extends BaseServiceInterface
{
    public function updateWorkingHours(int $id, array $data);

    public function updateOwners(int $id, array $data);

    public function toggleIsActive(int $id): bool;
}
