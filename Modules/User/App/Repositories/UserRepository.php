<?php

namespace Modules\User\App\Repositories;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\User\App\Events\UserUpdated;
use Modules\User\App\Models\User;
use Prettus\Repository\Eloquent\BaseRepository;

class UserRepository extends BaseRepository
{
    use UploadFileTrait;

    public function model()
    {
        return User::class;
    }

    public function getUserRoutShifts(int $userId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->findOrFail($userId)->routeShifts()->filter($filters);
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }
        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }
        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    public function updateUserImage(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);
        if (request()->hasFile('image') && $data['image']) {
            if ($updatedItem->image) {
                $this->deleteFile($updatedItem->image);
            }

            $data['image'] = $this->uploadFile(request()->file('image'), User::FILES_DIRECTORY);
        }
        $updatedItem->update(['image' => $data['image']]);

        return $updatedItem;
    }

    public function updateUserLanguage(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->update(['preferable_language' => $data['language']]);

        return $updatedItem;
    }

    public function deleteOne(int $id)
    {
        $model = $this->model->findOrFail($id);
        if ($model->image) {
            $this->deleteFile($model->image);
        }

        return $model->delete();
    }

    public function setFcmToken(array $data)
    {
        try {
            DB::beginTransaction();
            $updated = request()->user()->fcmTokens()->updateOrCreate(
                ['token' => $data['token']],
                [
                    'device_id' => $data['device_id'],
                ]
            );
            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    public function getUserNotificationSettings($user)
    {
        if (! $user) {
            return null;
        }

        $notificationSetting = $user->notificationSettings()->firstOrNew([]);

        // Save the new notification setting record if it's not already saved
        if (! $notificationSetting->exists) {
            $notificationSetting->save();
        }

        return $notificationSetting;
    }

    public function updateUserLastLoginAt($user)
    {

        $user->update([
            'last_login_at' => Carbon::now(),
        ]);
    }

    public function toggleUserStatus(int $id)
    {
        $user = $this->model->findOrFail($id);

        $user->status = $user->status === 1 ? 0 : 1;

        $user->save();

        return $user;
    }

    public function verify($userId)
    {
        DB::beginTransaction();
        try {

            $user = $this->model->findOrFail($userId);

            $status = 1;

            $user->update([
                'verified_at' => Carbon::now(),
                'phone_verified_at' => Carbon::now(),
                'status' => $status,
            ]);

            $user->otps()->delete();
            DB::commit();

            return true;
        } catch (\Throwable $th) {

            DB::rollBack();

            return false;
        }
    }

    public function updatePassword(User $user, $password)
    {
        return $user->update([
            'password' => $password,
            'must_change_password' => false,
        ]);
    }

    /**
     * Get users count for export with filters
     */
    public function getUsersCountForExport(array $filters = []): int
    {
        return $this->filter($filters)->count();
    }

    public function createOne(array $data)
    {
        try {
            DB::beginTransaction();

            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), directory: User::FILES_DIRECTORY);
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

            $user = $this->model->findOrFail($id);
            if (request()->hasFile('image')) {
                if ($user->image) {
                    $this->deleteFile($user->image);
                }
                $data['image'] = $this->uploadFile(request()->file('image'), User::FILES_DIRECTORY);
            }

            $updated = $user->update($data);

            DB::commit();
            event(new UserUpdated($user));

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * Get all drivers with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);
        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get all tenant users with filtering and pagination
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters)->where('tenant_id', $tenantId);
        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one user by ID with relationships and field selection
     *
     * @return User|null
     */
    public function getOneById($id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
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

    public function findByIdentity(string $identity): ?User
    {
        return $this->model->where('email', $identity)
            ->orWhere('username', $identity)
            ->orWhere('phone', $identity)
            ->orWhere('normalized_phone', $identity)
            ->first();
    }

    public function findByPhone(string $phone): ?User
    {
        return $this->model
            ->where('phone', $phone)
            ->orWhere('normalized_phone', $phone)
            ->first();
    }

    public function getUserParents(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->findOrFail($id)->parents()->filter($filters);

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    public function getUserChildren(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->findOrFail($id)->children()->filter($filters);
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    public function restoreUserAccount(int $id)
    {
        $user = $this->model->findOrFail($id);
        $user->update(['deleted_by_user_at' => null]);

        return $user;
    }
}
