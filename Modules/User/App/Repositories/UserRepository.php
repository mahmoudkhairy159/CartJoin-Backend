<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\User\App\Models\User;

class UserRepository extends CustomBaseRepository
{
    use UploadFileTrait;

    public function model(): string
    {
        return User::class;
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

    public function updateUserLastLoginAt($user)
    {

        $user->update([
            'last_login_at' => Carbon::now(),
        ]);
    }

    public function toggleIsActive(int $id)
    {
        $user = $this->model->findOrFail($id);

        $user->is_active = $user->is_active === 1 ? 0 : 1;

        $user->save();

        return $user;
    }

    public function verify($userId)
    {
        DB::beginTransaction();
        try {

            $user = $this->model->findOrFail($userId);

            $isActive = 1;

            $user->update([
                'verified_at' => Carbon::now(),
                'phone_verified_at' => Carbon::now(),
                'is_active' => $isActive,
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
            'must_change_password' => 0,
        ]);
    }

    /**
     * Get all tenant users with filtering and pagination.
     * Reuses the base query-option/sorting helpers to avoid duplicating that logic.
     *
     * @return Builder
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters)->where('tenant_id', $tenantId);
        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Idempotently register/update an FCM device token for the authenticated
     * customer. The owning user is always the authenticated actor — never an
     * actor-supplied id — so a device token can never be attached to another
     * customer's account.
     */
    public function setFcmToken(array $data): mixed
    {
        $user = $this->model->findOrFail(Auth::guard('user-api')->id());

        return $user->fcmTokens()->updateOrCreate(
            ['token' => $data['token']],
            ['device_id' => $data['device_id'] ?? null]
        );
    }

    public function findByIdentity(string $identity): ?User
    {
        return $this->model->where('email', $identity)
            ->orWhere('username', $identity)
            ->orWhere('phone', $identity)
            ->orWhere('normalized_phone', $identity)
            ->first();
    }

    /**
     * SEC-002 — resolve an already-linked social identity, scoped to the
     * tenant. Checked before any email-based lookup so a provider identity
     * always maps to the same account it was originally linked to.
     */
    public function findByProviderIdentity(string $provider, string $providerId, int $tenantId): ?User
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->whereHas('authProviders', function ($query) use ($provider, $providerId) {
                $query->where('provider', $provider)->where('provider_id', $providerId);
            })
            ->first();
    }

    /**
     * SEC-002 — exact, tenant-scoped, non-null email match only. Never
     * matches a null/empty email, which is what allowed social auth to
     * select an arbitrary null-email row.
     */
    public function findByEmailAndTenant(string $email, int $tenantId): ?User
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('email', $email)
            ->first();
    }

    public function findByPhone(string $phone): ?User
    {
        return $this->model
            ->where('phone', $phone)
            ->orWhere('normalized_phone', $phone)
            ->first();
    }

    public function restoreUserAccount(int $id)
    {
        $user = $this->model->findOrFail($id);
        $user->update(['deleted_by_user_at' => null]);

        return $user;
    }
}
