<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;

class VendorAdminRepository extends CustomBaseRepository implements VendorAdminRepositoryInterface
{
    public function workspaceId(int $id): int
    {
        return (int) VendorAdmin::query()->findOrFail($id)->vendor_id;
    }

    public function updateProfile(VendorAdmin $actor, array $attributes): VendorAdmin
    {
        return $this->update($attributes, $actor->id);
    }

    public function model(): string
    {
        return VendorAdmin::class;
    }

    /**
     * No file fields on vendor_admins (no image/avatar column).
     */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * Get all vendor admins for a specific vendor with filtering/relations/sorting.
     * Returns an unexecuted Builder so the caller can paginate.
     */
    public function getAllVendorAdmins(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('vendor_id', $vendorId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find an admin by identity (email) for uniqueness/import lookups.
     */
    public function findByIdentity(string $identity): ?VendorAdmin
    {
        $phone = PhoneNormalizer::normalizePhone($identity);

        return $this->model->where('email', $identity)->when($phone !== null, fn ($query) => $query->orWhereIn('phone', [$identity, $phone, '+'.$phone]))->first();
    }

    /**
     * Find a vendor admin by email (used by the password-reset flow).
     */
    public function findByEmail(string $email): ?VendorAdmin
    {
        return $this->findByIdentity($email);
    }

    /**
     * Update the vendor admin's password (Hash mutator runs on the model).
     */
    public function updatePassword(VendorAdmin $vendorAdmin, string $password): bool
    {
        return $vendorAdmin->update(['password' => $password]);
    }

    public function setFcmToken(array $data): bool
    {
        $vendorAdmin = $this->model->findOrFail(auth()->guard('vendor-api')->id());
        $endpoints = app(NotificationPushEndpointRepositoryInterface::class);

        return $endpoints->register($vendorAdmin, $data, staffSession: $endpoints->staffSession('vendor-api'));
    }

    public function getVendorAdminsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function lockVendors(int ...$vendorIds): void
    {
        Vendor::query()->whereKey(array_unique($vendorIds))->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockWorkspaceStatus(int $vendorId, int $tenantId): ?int
    {
        $status = DB::table('tenant_vendors')->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)
            ->lockForUpdate()->value('status');

        return $status === null ? null : (int) $status;
    }

    public function hasApprovedWorkspace(int $vendorId, ?int $tenantId): bool
    {
        return DB::table('tenant_vendors')->join('vendors', 'vendors.id', '=', 'tenant_vendors.vendor_id')
            ->join('tenants', 'tenants.id', '=', 'tenant_vendors.tenant_id')
            ->where('tenant_vendors.vendor_id', $vendorId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_vendors.tenant_id', $tenantId))
            ->where('tenant_vendors.status', TenantVendorStatus::APPROVED->value)
            ->where('tenants.is_active', 1)->whereNull('tenants.archived_at')
            ->where('vendors.is_active', 1)->exists();
    }

    public function workspaceActor(int $vendorId, int $actorId): ?VendorAdmin
    {
        return VendorAdmin::query()->where('vendor_id', $vendorId)
            ->whereHas('vendor', fn ($query) => $query->where('is_active', 1))
            ->with(['role' => fn ($role) => $role->where('vendor_id', $vendorId)
                ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())])
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->find($actorId);
    }

    public function ownerCandidates(int $vendorId, ?int $excludedStaffId, ?int $excludedRoleId): Collection
    {
        return VendorAdmin::query()
            ->with(['role' => fn ($query) => $query->where('vendor_id', $vendorId)
                ->when(DB::transactionLevel() > 0, fn ($role) => $role->lockForUpdate())])
            ->where('vendor_id', $vendorId)
            ->when($excludedStaffId !== null, fn ($query) => $query->where('id', '!=', $excludedStaffId))
            ->where('is_owner', 1)
            ->where('is_active', 1)
            ->where('blocked', 0)
            ->when($excludedRoleId !== null, fn ($query) => $query->where('role_id', '!=', $excludedRoleId))
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
            ->get();
    }

    public function lockStaff(int $vendorId, int $staffId, ?int $actorVendorId): ?VendorAdmin
    {
        return VendorAdmin::query()->where('vendor_id', $vendorId)
            ->when($actorVendorId !== null, fn ($query) => $query->where('vendor_id', $actorVendorId))
            ->lockForUpdate()->find($staffId);
    }

    public function workspaceIncludingRemoved(int $id): int
    {
        return (int) VendorAdmin::withRemoved()->findOrFail($id)->vendor_id;
    }

    public function lockIncludingRemoved(int $vendorId, int $id): VendorAdmin
    {
        return VendorAdmin::withRemoved()->where('vendor_id', $vendorId)->lockForUpdate()->findOrFail($id);
    }

    public function saveAccountState(VendorAdmin $admin, array $changes): void
    {
        if (! $admin->update($changes)) {
            throw new \RuntimeException('Vendor staff account was not saved.');
        }
    }

    public function emailInUse(string $email): bool
    {
        return VendorAdmin::withRemoved()->where('email', $email)->exists();
    }

    public function saveDetails(VendorAdmin $admin, int $targetVendorId, array $profile, array $address): void
    {
        if ($profile !== []) {
            $record = $admin->profile()->lockForUpdate()->firstOrNew();
            if (! $record->fill(['admin_id' => $admin->id] + $profile)->save()) {
                throw new \RuntimeException('Vendor staff profile was not saved.');
            }
        }

        if ($address === [] && (int) $admin->vendor_id === $targetVendorId) {
            return;
        }

        $record = $admin->address()->where('vendor_id', $admin->vendor_id)->lockForUpdate()->firstOrNew();
        if (! $record->exists && $address === []) {
            return;
        }

        if (! $record->fill(['vendor_id' => $targetVendorId, 'admin_id' => $admin->id] + $address)->save()) {
            throw new \RuntimeException('Vendor staff address was not saved.');
        }
    }

    public function staffWithDetails(int $vendorId, int $id): VendorAdmin
    {
        return VendorAdmin::query()->where('vendor_id', $vendorId)
            ->with(['profile', 'address' => fn ($address) => $address->where('vendor_id', $vendorId)])->findOrFail($id);
    }
}
