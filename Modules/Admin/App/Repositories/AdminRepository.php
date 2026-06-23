<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Prettus\Repository\Eloquent\BaseRepository;

class AdminRepository extends BaseRepository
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
     * Update admin login attempts
     */
    public function updateLoginAttempts(int $adminId, int $attempts, ?string $lastFailedAt = null): bool
    {
        $data = [
            'login_attempts' => $attempts,
        ];

        if ($lastFailedAt !== null) {
            $data['last_failed_login_at'] = $lastFailedAt;
        }

        return $this->update($data, $adminId) !== false;
    }

    /**
     * Reset login attempts
     */
    public function resetLoginAttempts(int $adminId): bool
    {
        return $this->update([
            'login_attempts' => 0,
            'last_failed_login_at' => null,
        ], $adminId) !== false;
    }

    /**
     * Block admin account
     */
    public function blockAdmin(int $adminId): bool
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
     * Get filtered admins with pagination
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Builder
    {
        // $query = $this->model->where('id', '!=', Auth::id())->filter($filters);
        $query = $this->model->filter($filters);
        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Get one admin by ID with relationships and field selection
     *
     * @return Admin|null
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }

    public function createOne(array $data)
    {
        try {
            DB::beginTransaction();

            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), Admin::FILES_DIRECTORY);
            }

            $created = $this->model->create($data);

            DB::commit();

            return $created;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    public function updateOne(array $data, $id)
    {
        try {
            DB::beginTransaction();

            $admin = $this->model->findOrFail($id);

            // Handle password update
            if (! isset($data['password']) || ! $data['password']) {
                unset($data['password']);
            }

            // Reset login attempts if unblocked
            if (isset($data['blocked']) && $data['blocked'] == 0) {
                $data['login_attempts'] = 0;
            }
            if (request()->hasFile('image')) {
                if ($admin->image) {
                    $this->deleteFile($admin->image);
                }
                $data['image'] = $this->uploadFile(request()->file('image'), Admin::FILES_DIRECTORY);
            }

            $updated = $admin->update($data);

            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    public function deleteOne($id)
    {
        try {
            DB::beginTransaction();

            $admin = $this->model->findOrFail($id);
            if ($admin->image) {
                $this->deleteFile($admin->image);
            }
            $deleted = $admin->delete();
            DB::commit();

            return $deleted;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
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

    private function applyQueryOptions($query, array $with, array $selected, array $withCount): void
    {
        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }
    }

    private function applySorting($query, ?string $sortBy, string $sortDirection): void
    {
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);

            return;
        }

        $query->orderBy('created_at', $sortDirection);
    }
}
