<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Traits\UploadFileTrait;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Contracts\TenantOwnerServiceInterface;
use Modules\Tenant\App\Models\TenantOwner;
use Illuminate\Support\Collection;

class TenantOwnerService implements TenantOwnerServiceInterface
{
    use UploadFileTrait;

    /**
     * Sync tenant owners (create or update).
     *
     * @param int $tenantId
     * @param array $owners
     * @param array $deletedOwners
     * @return Collection
     */
    public function syncTenantOwners(int $tenantId, array $owners, array $deletedOwners = []): Collection
    {
        return DB::transaction(function () use ($tenantId, $owners, $deletedOwners) {
            $syncedOwners = collect();

            foreach ($owners as $ownerData) {
                $owner = TenantOwner::updateOrCreate(
                    [
                        'tenant_id' => $tenantId,
                        'id' => $ownerData['id'] ?? null,
                    ],
                    [
                        'name' => $ownerData['name'],
                        'title' => $ownerData['title'] ?? null,
                        'phone' => $ownerData['phone'] ?? null,
                        'email' => $ownerData['email'] ?? null,
                        'status' => $ownerData['status'] ?? true,
                    ]
                );

                if (isset($ownerData['image'])) {
                    $this->handleImage($owner, $ownerData['image']);
                }

                $syncedOwners->push($owner);
            }
            $this->deleteMissingOwners(collect($owners), $deletedOwners);

            return $syncedOwners;
        });
    }

    /**
     * Handle image upload for owner.
     *
     * @param TenantOwner $owner
     * @param mixed $image
     * @return void
     */
    private function handleImage(TenantOwner $owner, $image): void
    {
        if (is_string($image)) {
            // If image is a string (existing image path), do nothing
            return;
        }

        // If it's a file upload
        if ($image) {
            // Delete old image if exists
            if ($owner->image) {
                $this->deleteFile($owner->image);
            }

            // Upload new image
            $imagePath = $this->uploadFile($image, TenantOwner::FILES_DIRECTORY);
            $owner->update(['image' => $imagePath]);
        }
    }

    /**
     * Delete owners that are not in the sync list.
     *
     * @param Collection $owners
     * @param array $deletedOwners
     * @return void
     */
    private function deleteMissingOwners(Collection $owners, array $deletedOwners): void
    {
        if (!empty($deletedOwners)) {
            $ownersToDelete = TenantOwner::whereIn('id', $deletedOwners)->get();

            foreach ($ownersToDelete as $owner) {
                if ($owner->image) {
                    $this->deleteFile($owner->image);
                }
                $owner->delete();
            }
        }
    }

    /**
     * Create a single tenant owner.
     *
     * @param array $data
     * @return TenantOwner
     */
    public function create(array $data): TenantOwner
    {
        $owner = TenantOwner::create($data);

        if (isset($data['image'])) {
            $this->handleImage($owner, $data['image']);
        }

        return $owner;
    }

    /**
     * Update a tenant owner.
     *
     * @param int $id
     * @param array $data
     * @return TenantOwner
     */
    public function update(int $id, array $data): TenantOwner
    {
        $owner = TenantOwner::findOrFail($id);
        $owner->update($data);

        if (isset($data['image'])) {
            $this->handleImage($owner, $data['image']);
        }

        return $owner;
    }

    /**
     * Delete a tenant owner.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $owner = TenantOwner::findOrFail($id);

        if ($owner->image) {
            $this->deleteFile($owner->image);
        }

        return $owner->delete();
    }
}
