<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

interface PermissionServiceInterface
{
    /**
     * Get all permissions from ACL
     *
     * @return array
     */
    public function getAllPermissions(): array;
}
