<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Scopes\NotSelfDeletedScope;
use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;

class UserRepository extends CustomBaseRepository implements UserRepositoryInterface
{
    public function registerCentralCustomer(array $attributes): User
    {
        $user = $this->create($attributes);
        if (! $user->exists) {
            throw new \RuntimeException('Customer identity was not saved.');
        }

        return $user;
    }

    use UploadFileTrait;

    public function model(): string
    {
        return User::class;
    }

    public function belongsToTenant(int $tenantId, int $userId): bool
    {
        return $this->model->newQuery()->whereKey($userId)
            ->whereHas('tenantCustomers', fn (Builder $query) => $query->where('tenant_customers.tenant_id', $tenantId))
            ->exists();
    }

    public function lockCentralCustomer(int $id): ?User
    {
        return $this->model->newQuery()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * DATA-003 — staged replacement: upload the new object first, commit the
     * database reference, and only then delete the old object. If upload or
     * persistence fails, the row keeps pointing at the still-existing old
     * key; if persistence fails after a successful upload, the orphaned new
     * upload is compensated (deleted) instead of the old valid one.
     */
    public function updateUserImage(int $id, array $data): User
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

    public function updateUserLanguage(int $id, array $data): User
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->update(['preferable_language' => $data['language']]);

        return $updatedItem;
    }

    public function updateUserPreferences(int $id, array $data): User
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->update(['dark_mode' => (int) $data['dark_mode']]);

        return $updatedItem;
    }

    public function updateUserLastLoginAt(User $user): void
    {

        if (! $user->update(['last_login_at' => Carbon::now()])) {
            throw new \RuntimeException('Customer login time was not saved.');
        }
    }

    public function toggleIsActive(int $id): User
    {
        $user = $this->model->findOrFail($id);

        $user->is_active = $user->is_active === 1 ? 0 : 1;

        $user->save();

        return $user;
    }

    public function verify(int $userId): bool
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

    /**
     * Get all tenant users with filtering and pagination.
     * Reuses the base query-option/sorting helpers to avoid duplicating that logic.
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Builder
    {
        $query = $this->model->filter($filters)->whereHas('tenantCustomers', fn ($q) => $q->where('tenant_customers.tenant_id', $tenantId))->where('is_guest', 0);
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
    public function setFcmToken(array $data, ?int $sessionId = null): mixed
    {
        $user = $this->model->findOrFail(Auth::guard('user-api')->id());

        return app(NotificationPushEndpointRepositoryInterface::class)->register($user, $data, $sessionId);
    }

    /**
     * Resolve the central customer identity. Ambiguous legacy data fails closed.
     * The optional tenant argument remains for compatibility and never filters
     * the identity by signup origin.
     */
    public function findByIdentity(string $identity, ?int $tenantId = null): ?User
    {
        $key = mb_strtolower(trim($identity));
        $matches = $this->model->where('is_guest', 0)
            ->where(function ($query) use ($key): void {
                foreach (['email', 'username', 'phone', 'normalized_phone'] as $column) {
                    $query->orWhereRaw("LOWER(TRIM({$column})) = ?", [$key]);
                }
            })->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * SEC-002 — resolve an already-linked global social identity. Checked before any email-based lookup so a provider identity
     * always maps to the same account it was originally linked to.
     */
    public function findByProviderIdentity(string $provider, string $providerId, int $tenantId): ?User
    {
        return $this->model
            ->where('is_guest', 0)
            ->whereHas('authProviders', function ($query) use ($provider, $providerId) {
                $query->where('provider', $provider)->where('provider_id', $providerId);
            })
            ->first();
    }

    /**
     * SEC-002 — exact global, non-null email match only. Never
     * matches a null/empty email, which is what allowed social auth to
     * select an arbitrary null-email row.
     */
    public function findByEmailAndTenant(string $email, int $tenantId): ?User
    {
        return $this->model
            ->where('is_guest', 0)
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])
            ->first();
    }

    public function findByPhone(string $phone, int $tenantId): ?User
    {
        return $this->model->where('is_guest', 0)
            ->where(fn ($query) => $query->where('phone', $phone)->orWhere('normalized_phone', $phone))
            ->first();
    }

    /**
     * BUG-003 — the one explicit, authorized path allowed to see and mutate
     * a self-deleted row; deliberately bypasses the model's default
     * `NotSelfDeletedScope` (every other repository method stays scoped).
     */
    public function lockClosedCustomer(int $id): User
    {
        return $this->model->withoutGlobalScope(NotSelfDeletedScope::class)
            ->where('is_guest', 0)->whereNotNull('deleted_by_user_at')->whereNull('account_erased_at')->lockForUpdate()->findOrFail($id);
    }

    public function closedCustomer(int $id): User
    {
        return $this->model->withoutGlobalScope(NotSelfDeletedScope::class)
            ->where('is_guest', 0)->whereNotNull('deleted_by_user_at')->findOrFail($id);
    }

    protected function applyTenantPredicate(Builder $query): Builder
    {
        $context = app(TenantContextInterface::class);
        if ($context->surface() === Surface::TENANT_ADMIN || Auth::guard('tenant-api')->check()) {
            $tenantId = $context->id();

            return $tenantId === null ? $query->whereRaw('1 = 0') : $query
                ->where('users.is_guest', 0)
                ->whereHas('tenantCustomers', fn ($q) => $q->where('tenant_customers.tenant_id', $tenantId));
        }

        return $query;
    }

    protected function applySorting(Builder $query, ?string $sortBy = null, string $sortDirection = 'desc'): void
    {
        $context = app(TenantContextInterface::class);
        if ($context->surface() === Surface::TENANT_ADMIN && in_array($sortBy, ['created_at', 'updated_at', 'is_active'], true)) {
            $query->orderBy(TenantCustomer::query()->select($sortBy)
                ->whereColumn('user_id', 'users.id')->where('tenant_id', $context->id())->limit(1), $sortDirection);

            return;
        }
        parent::applySorting($query, $sortBy, $sortDirection);
    }

    public function loadOriginTenant(User $user): void
    {
        $user->load('tenant');
    }

    public function saveSecurityChanges(User $user, array $changes): void
    {
        if (! $user->forceFill($changes)->save()) {
            throw new \RuntimeException('Customer account state was not saved.');
        }
        $user->fcmTokens()->delete();
        app(NotificationPushEndpointRepositoryInterface::class)->revoke($user);
    }

    public function saveProviderIdentity(User $user, string $provider, string $providerId, string $email, ?string $avatar): void
    {
        $identity = $user->authProviders()->lockForUpdate()
            ->firstOrNew(['provider' => $provider, 'provider_id' => $providerId]);
        if (! $identity->fill(['provider_email' => $email, 'provider_avatar' => $avatar])->save()) {
            throw new \RuntimeException('Customer provider identity was not saved.');
        }
    }
}
