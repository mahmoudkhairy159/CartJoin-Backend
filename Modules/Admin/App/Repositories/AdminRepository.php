<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use App\Support\PhoneNormalizer;
use App\Traits\UploadFileTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Repositories\NotificationPushEndpointRepository;

class AdminRepository extends CustomBaseRepository
{
    use UploadFileTrait;

    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return Admin::class;
    }

    /**
     * Get admins count for export estimation.
     */
    public function getAdminsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Find admin by email
     */
    public function findByEmail(string $email): ?Admin
    {
        return $this->findByIdentity($email);
    }

    /**
     * Find admin by identity (email or username)
     */
    public function findByIdentity(string $identity): ?Admin
    {
        return $this->model->where('email', $identity)
            ->orWhereIn('phone', array_filter([$identity, PhoneNormalizer::normalizePhone($identity), '+'.PhoneNormalizer::normalizePhone($identity)]))
            ->orWhere('username', $identity)
            ->first();
    }

    /**
     * Block admin account
     */
    public function block(int $adminId): bool
    {
        return $this->update(['blocked' => 1], $adminId) !== false;
    }

    /**
     * Update admin password
     */
    public function updatePassword(int $adminId, string $hashedPassword): bool
    {
        return $this->update(['password' => $hashedPassword], $adminId) !== false;
    }

    /**
     * Deactivate an admin: set is_active = 0 explicitly (never toggles).
     * Idempotent — calling this on an already-inactive admin is a no-op that
     * still succeeds. Throws ModelNotFoundException (→ 404) if the id is gone.
     * The returned model's `wasChanged()` tells callers whether the row moved.
     */
    public function deactivateAdmin(int $adminId): Admin
    {
        return DB::transaction(function () use ($adminId): Admin {
            $admin = $this->model->findOrFail($adminId);
            $admin->is_active = 0;
            $admin->save();

            return $admin;
        });
    }

    /**
     * Reactivate an admin: set is_active = 1 explicitly (never toggles).
     * Idempotent — calling this on an already-active admin is a no-op that
     * still succeeds. Throws ModelNotFoundException (→ 404) if the id is gone.
     * The returned model's `wasChanged()` tells callers whether the row moved.
     */
    public function reactivateAdmin(int $adminId): Admin
    {
        return DB::transaction(function () use ($adminId): Admin {
            $admin = $this->model->findOrFail($adminId);
            $admin->is_active = 1;
            $admin->save();

            return $admin;
        });
    }

    /**
     * Toggle an admin's is_active flag (1 ⇄ 0). NOT idempotent — two calls
     * return the admin to its original state. This is an explicit, honestly
     * named toggle endpoint (POST /{id}/toggle-status), distinct from the
     * idempotent deactivate/reactivate routes (BUG-002). Gated under the
     * admins.update permission, matching every sibling module's convention.
     * Throws ModelNotFoundException (→ 404) if the id is gone.
     */
    public function toggleIsActive(int $adminId): Admin
    {
        return DB::transaction(function () use ($adminId): Admin {
            $admin = $this->model->findOrFail($adminId);
            $admin->is_active = $admin->is_active === 1 ? 0 : 1;
            $admin->save();

            return $admin;
        });
    }

    /**
     * Map the request image upload to the model's image attribute.
     * CustomBaseRepository::createOne/updateOne/deleteOne handle the actual
     * upload, replace-on-update, and delete-on-destroy automatically.
     */
    protected function fileFields(): array
    {
        return ['image' => 'image'];
    }

    /**
     * Delegate to the base implementation: it wraps in a transaction and
     * resolves the image upload declared in fileFields() before creating.
     */
    public function createOne(array $data)
    {
        return parent::createOne($data);
    }

    public function updateOne(array $data, $id)
    {
        // Normalize admin-specific fields before the base handles files + update.
        // The password mutator (Hash::make) runs on the model, so we must NOT
        // pass an empty/null password through — it would overwrite the hash.
        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        // Reset login attempts when an admin is unblocked.
        if (isset($data['blocked']) && $data['blocked'] == 0) {
            $data['login_attempts'] = 0;
        }

        return parent::updateOne($data, $id);
    }

    /**
     * Delegate to the base implementation: it wraps in a transaction and
     * deletes any file declared in fileFields() before removing the record.
     */
    public function deleteOne($id)
    {
        return parent::deleteOne($id);
    }

    public function setFcmToken(array $data)
    {
        $admin = $this->model->findOrFail(Auth::guard('admin-api')->id());
        $endpoints = app(NotificationPushEndpointRepository::class);

        return $endpoints->register($admin, $data, staffSession: $endpoints->staffSession('admin-api'));
    }

    public function getFcmToken()
    {
        $admin = $this->model->findOrFail(Auth::guard('admin-api')->id());

        return app(NotificationPushEndpointRepository::class)->active($admin)->pluck('token')->all();
    }
}
