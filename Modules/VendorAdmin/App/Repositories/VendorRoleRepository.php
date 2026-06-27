<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\VendorAdmin\App\Models\VendorRole;

class VendorRoleRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return VendorRole::class;
    }

    public function fileFields(): array
    {
        return [];
    }
}
