<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\User\App\Contracts\UserAddressRepositoryInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\UserAddress;

class UserAddressRepository extends CustomBaseRepository implements UserAddressRepositoryInterface
{
    private const AREA_RELATIONS = ['country.translations', 'state.translations', 'city.translations'];

    public function model(): string
    {
        return UserAddress::class;
    }

    /**
     * Addresses carry no file uploads — override the default image mapping so
     * the base repository never invokes the model's file directory (which
     * UserAddress, a non-upload model, does not define).
     */
    protected function fileFields(): array
    {
        return [];
    }

    public function paginateOwned(int $userId, array $filters, array $with, array $selected, array $withCount, int $perPage): LengthAwarePaginator
    {
        return $this->getAll(
            array_merge($filters, ['userId' => $userId]),
            array_merge(self::AREA_RELATIONS, $with),
            $selected,
            withCount: $withCount,
        )->paginate(ApiPagination::limit($perPage));
    }

    public function findOwned(int $userId, int $addressId, array $with = []): UserAddress
    {
        return $this->getAll(['userId' => $userId], array_merge(self::AREA_RELATIONS, $with))
            ->whereKey($addressId)->firstOrFail();
    }

    public function lockOwned(int $userId, int $addressId): UserAddress
    {
        return $this->getAll(['userId' => $userId])->whereKey($addressId)->lockForUpdate()->firstOrFail();
    }

    public function withArea(UserAddress $address): UserAddress
    {
        return $address->load(self::AREA_RELATIONS);
    }

    public function clearDefaults(UserAddress $address): void
    {
        foreach (['default_shipping_address_id', 'default_billing_address_id'] as $column) {
            TenantCustomer::query()->where('tenant_id', $address->tenant_id)
                ->where('user_id', $address->user_id)->where($column, $address->id)
                ->update([$column => null]);
        }
    }
}
