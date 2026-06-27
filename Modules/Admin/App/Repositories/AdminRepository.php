<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use App\Traits\UploadFileTrait;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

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
        return $this->findWhere(['email' => $email])->first();
    }

    /**
     * Find admin by identity (email or username)
     */
    public function findByIdentity(string $identity): ?Admin
    {
        return $this->model->where('email', $identity)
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
    public function updatePassword(int $adminId, string $hashedPassword, ?string $rememberToken = null): bool
    {
        $data = ['password' => $hashedPassword];

        if ($rememberToken !== null) {
            $data['remember_token'] = $rememberToken;
        }

        return $this->update($data, $adminId) !== false;
    }

    /**
     * Toggle the admin's is_active flag (1 ⇄ 0).
     * Required by AdminService::toggleIsActive() — was missing, which let the
     * call fall through to Prettus's __call() magic and fail at runtime.
     */
    public function toggleIsActive(int $adminId): bool
    {
        $admin = $this->model->findOrFail($adminId);
        $admin->is_active = $admin->is_active === 1 ? 0 : 1;

        return (bool) $admin->save();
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

    public function deactivateAdmin(int $adminId): bool
    {
        return $this->update(['is_active' => 0], $adminId) !== false;
    }

    public function setFcmToken(array $data)
    {
        $admin = $this->model->findOrFail(Auth::id());

        return $admin->fcmTokens()->updateOrCreate(
            ['token' => $data['token']],
            ['device_id' => $data['device_id']]
        );
    }

    public function getFcmToken()
    {
        $admin = $this->model->findOrFail(Auth::id());

        return $admin->fcmTokens()->pluck('token')->toArray() ?? '';
    }
}
