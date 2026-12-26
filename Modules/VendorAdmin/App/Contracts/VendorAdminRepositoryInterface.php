<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    public function lockVendors(int ...$vendorIds): void;

    public function lockWorkspaceStatus(int $vendorId, int $tenantId): ?int;

    public function hasApprovedWorkspace(int $vendorId, ?int $tenantId): bool;

    public function workspaceActor(int $vendorId, int $actorId): ?VendorAdmin;

    public function ownerCandidates(int $vendorId, ?int $excludedStaffId, ?int $excludedRoleId): Collection;

    public function lockStaff(int $vendorId, int $staffId, ?int $actorVendorId): ?VendorAdmin;

    public function workspaceIncludingRemoved(int $id): int;

    public function lockIncludingRemoved(int $vendorId, int $id): VendorAdmin;

    public function saveAccountState(VendorAdmin $admin, array $changes): void;

    public function emailInUse(string $email): bool;

    public function saveDetails(VendorAdmin $admin, int $targetVendorId, array $profile, array $address): void;

    public function staffWithDetails(int $vendorId, int $id): VendorAdmin;
}
