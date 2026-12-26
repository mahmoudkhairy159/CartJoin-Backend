<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;

interface VendorAdminRepositoryInterface extends CrudRepositoryInterface
{
    public function workspaceId(int $id): int;

    public function updateProfile(VendorAdmin $actor, array $attributes): VendorAdmin;

    public function getAllVendorAdmins(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findByIdentity(string $identity): ?VendorAdmin;

    public function findByEmail(string $email): ?VendorAdmin;

    public function updatePassword(VendorAdmin $vendorAdmin, string $password): bool;

    public function setFcmToken(array $data): bool;

    public function getVendorAdminsCountForExport(array $filters = []): int;
}
