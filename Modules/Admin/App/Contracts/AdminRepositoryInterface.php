<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface AdminRepositoryInterface extends CrudRepositoryInterface
{
    public function refreshedProfile(int $id): Admin;

    public function getAdminsCountForExport(array $filters = []): int;

    public function findByEmail(string $email): ?Admin;

    public function findByIdentity(string $identity): ?Admin;

    public function block(int $adminId): bool;

    public function updatePassword(int $adminId, string $hashedPassword): bool;

    public function deactivateAdmin(int $adminId): Admin;

    public function reactivateAdmin(int $adminId): Admin;

    public function toggleIsActive(int $adminId): Admin;

    public function setFcmToken(array $data): bool;

    public function getFcmToken(): array;

    public function hasOtherActivePrivilegedAdmin(int $exceptId): bool;
}
