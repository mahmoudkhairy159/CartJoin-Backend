<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

interface PermissionRepositoryInterface
{
    public function getAllPermissions(): array;
}
