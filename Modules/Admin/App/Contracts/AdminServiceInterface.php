<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface AdminServiceInterface extends BaseServiceInterface
{
    public function findByEmail(string $email): ?Admin;

    public function block(int $adminId): bool;

    public function toggleIsActive(int $adminId): bool;

}
