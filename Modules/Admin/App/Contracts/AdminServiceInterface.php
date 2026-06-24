<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface AdminServiceInterface extends BaseServiceInterface
{
    public function findByEmail(string $email): ?Admin;

    public function updateLoginAttempts(int $adminId, int $attempts, ?string $lastFailedAt = null): bool;

    public function resetLoginAttempts(int $adminId): bool;

    public function blockAdmin(int $adminId): bool;

    public function updatePassword(int $adminId, string $password, ?string $rememberToken = null): bool;

    public function updateProfile(array $data, int $adminId): Admin;

    public function toggleIsActive(int $adminId): bool;
}
