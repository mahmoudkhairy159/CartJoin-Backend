<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Prettus\Repository\Eloquent\BaseRepository;

final class TenantCustomerRepository extends BaseRepository implements TenantCustomerRepositoryInterface
{
    public function model(): string
    {
        return TenantCustomer::class;
    }

    public function ensureRelationship(int $tenantId, int $userId): TenantCustomer
    {
        // firstOrCreate recovers concurrent unique-key collisions. Existing
        // local restrictions and preferences must never be reset by a login.
        $relationship = $this->model->where('tenant_id', $tenantId)->firstOrCreate([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        if (! $relationship->exists) {
            throw new \RuntimeException('Customer membership was not saved.');
        }

        return $relationship;
    }

    public function requireRelationship(?int $tenantId, int $userId, bool $lock = false): TenantCustomer
    {
        return TenantCustomer::query()->whereNotNull('tenant_id')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function updateAccess(TenantCustomer $relationship, array $changes): void
    {
        $this->persist($relationship, array_intersect_key($changes, ['is_active' => true, 'blocked' => true]));
    }

    public function alignRegistrationDates(TenantCustomer $relationship, User $customer): void
    {
        if ((int) $relationship->tenant_id !== (int) $customer->tenant_id || (int) $relationship->user_id !== (int) $customer->id) {
            throw new \LogicException('The membership does not belong to this customer and store.');
        }
        $this->persist($relationship, ['created_at' => $customer->created_at, 'updated_at' => $customer->updated_at]);
    }

    private function persist(TenantCustomer $relationship, array $changes): void
    {
        if (! $relationship->exists || ! $relationship->forceFill($changes)->save()) {
            throw new \RuntimeException('Customer membership was not saved.');
        }
    }
}
