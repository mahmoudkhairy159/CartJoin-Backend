<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

interface VendorPermissionRepositoryInterface
{
    public function getAllPermissions(): array;
}
