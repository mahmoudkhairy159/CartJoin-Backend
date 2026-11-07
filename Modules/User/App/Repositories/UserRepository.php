<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Scopes\NotSelfDeletedScope;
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

    /**
     * DATA-003 — staged replacement: upload the new object first, commit the
     * database reference, and only then delete the old object. If upload or
     * persistence fails, the row keeps pointing at the still-existing old
     * key; if persistence fails after a successful upload, the orphaned new
     * upload is compensated (deleted) instead of the old valid one.
     */
    public function updateUserImage(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);
        $oldImage = $updatedItem->image;

        if (request()->hasFile('image') && $data['image']) {
            $newImage = $this->uploadFile(request()->file('image'), User::FILES_DIRECTORY);

            try {
                $updatedItem->update(['image' => $newImage]);
            } catch (\Throwable $th) {
                $this->deleteFile($newImage);

                throw $th;
            }

            if ($oldImage) {
                $this->deleteFile($oldImage);
            }

            return $updatedItem;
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

    public function updateUserPreferences(int $id, array $data)
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->update(['dark_mode' => (int) $data['dark_mode']]);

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

    /**
     * TENANCY-001 — identity uniqueness is scoped to (tenant_id, identity),
     * so an unscoped lookup can return an arbitrary global match once two
     * tenants share the same email/phone/username. When `$tenantId` is
     * supplied (the customer-guard login path always supplies a trusted,
     * server-resolved tenant), the query is a defense-in-depth explicit
     * `tenant_id` predicate on top of any active-tenant global scope.
     */
    public function findByIdentity(string $identity, ?int $tenantId = null): ?User
    {
        return $this->model
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->where(function ($query) use ($identity) {
                $query->where('email', $identity)
                    ->orWhere('username', $identity)
                    ->orWhere('phone', $identity)
                    ->orWhere('normalized_phone', $identity);
            })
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

    public function findByPhone(string $phone, int $tenantId): ?User
    {
        return $this->model->where('tenant_id', $tenantId)
            ->where(fn ($query) => $query->where('phone', $phone)->orWhere('normalized_phone', $phone))
            ->first();
    }

    /**
     * BUG-003 — the one explicit, authorized path allowed to see and mutate
     * a self-deleted row; deliberately bypasses the model's default
     * `NotSelfDeletedScope` (every other repository method stays scoped).
     */
    public function restoreUserAccount(int $id)
    {
        $user = $this->model->withoutGlobalScope(NotSelfDeletedScope::class)->findOrFail($id);
        $user->update(['deleted_by_user_at' => null]);

        return $user;
    }
}
