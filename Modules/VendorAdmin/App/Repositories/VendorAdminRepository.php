<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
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

    /**
     * Soft-delete the vendor admin account (self-delete: sets deleted_by_user_at).
     */
    public function deleteAccount(int $id): bool
    {
        $model = $this->model->find($id);

        if (! $model) {
            return false;
        }

        return $model->update(['deleted_by_user_at' => now()]);
    }

    /**
     * Restore a soft-deleted vendor admin account.
     */
    public function restoreAccount(int $id): VendorAdmin
    {
        $model = $this->model->withRemoved()->findOrFail($id);
        $model->update(['deleted_by_user_at' => null]);

        return $model;
    }

    public function getVendorAdminsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function toggleIsActive(int $id): bool
    {
        $admin = $this->model->findOrFail($id);

        return $admin->update(['is_active' => ! $admin->is_active]);
    }

    public function deactivateAdmin(int $id): bool
    {
        return $this->update(['is_active' => 0], $id) !== false;
    }
}
