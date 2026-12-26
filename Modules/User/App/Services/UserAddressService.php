<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\User\App\Contracts\UserAddressRepositoryInterface;
use Modules\User\App\Contracts\UserAddressServiceInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\UserAddress;
use Modules\User\App\Traits\ValidatesAddressArea;

class UserAddressService implements UserAddressServiceInterface
{
    use ValidatesAddressArea;

    public function __construct(
        protected UserAddressRepositoryInterface $userAddressRepository,
        protected UserRepositoryInterface $userRepository,
    ) {}

    /**
     * Paginated list of the owning customer's addresses. The userId filter is
     * always force-applied so no other customer's addresses can ever be listed.
     *
     * @return LengthAwarePaginator<int, UserAddress>
     */
    public function listForUser(int $userId, array $filters = [], array $with = [], array $selected = ['*'], array $withCount = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->userAddressRepository->paginateOwned($userId, $filters, $with, $selected, $withCount, $perPage);
    }

    /**
     * Fetch one of the owning customer's addresses. A foreign or missing id
     * throws a "not found" exception the controller maps to 404 (Principle I).
     */
    public function findOneForUser(int $userId, int $addressId, array $with = []): UserAddress
    {
        return $this->userAddressRepository->findOwned($userId, $addressId, $with);
    }

    /**
     * Create a new address for the owning customer. tenant_id is resolved from
     * the active store context so the address is always
     * bound to the customer's tenant.
     */
    public function createForUser(int $userId, array $data): UserAddress
    {
        $user = $this->userRepository->getOneById($userId);

        if (! $user) {
            throw new ModelNotFoundException(__('basemodule::app.not-found'));
        }

        $data['user_id'] = $userId;
        $data['tenant_id'] = app(TenantContextInterface::class)->id();

        $created = $this->userAddressRepository->createOne($data);

        if (! $created) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $this->userAddressRepository->withArea($created);
    }

    /**
     * Update one of the owning customer's addresses. user_id/tenant_id are
     * never taken from the body, so an address cannot be re-assigned to
     * another customer.
     */
    public function updateForUser(int $userId, int $addressId, array $data): UserAddress
    {
        unset($data['user_id'], $data['tenant_id']);

        return DB::transaction(function () use ($userId, $addressId, $data): UserAddress {
            $address = $this->userAddressRepository->lockOwned($userId, $addressId);
            $current = $address->only(['country_id', 'state_id', 'city_id']);
            $changes = array_intersect_key($data, $current);
            if ($changes !== []) {
                $area = array_replace($current, $changes);
                Validator::make($area, $this->areaRules($area))->validate();
            }

            if (! $this->userAddressRepository->updateOne($data, $addressId)) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            return $this->userAddressRepository->withArea($address->refresh());
        });
    }

    /**
     * Delete one of the owning customer's addresses. When the deleted address
     * was a default shipping and/or billing address, the owning user's pointer
     * column(s) are cleared to null inside the same transaction (Clarifications)
     * — the delete is never blocked, and no dangling pointer is left behind.
     */
    public function deleteForUser(int $userId, int $addressId): bool
    {
        return DB::transaction(function () use ($userId, $addressId): bool {
            $address = $this->userAddressRepository->lockOwned($userId, $addressId);
            if (! $address->delete()) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            // A concurrent choice of another address must survive deletion.
            $this->userAddressRepository->clearDefaults($address);

            return true;
        });
    }

    /**
     * Set an address as the customer's default shipping address. Reuses the
     * model's single-pointer-column mechanism (REQ-029-002).
     */
    public function setDefaultShipping(int $userId, int $addressId): UserAddress
    {
        return DB::transaction(function () use ($userId, $addressId): UserAddress {
            $address = $this->userAddressRepository->lockOwned($userId, $addressId);
            $address->setAsDefaultShipping();

            return $this->userAddressRepository->withArea($address);
        });
    }

    /**
     * Set an address as the customer's default billing address. Reuses the
     * model's single-pointer-column mechanism (REQ-029-002).
     */
    public function setDefaultBilling(int $userId, int $addressId): UserAddress
    {
        return DB::transaction(function () use ($userId, $addressId): UserAddress {
            $address = $this->userAddressRepository->lockOwned($userId, $addressId);
            $address->setAsDefaultBilling();

            return $this->userAddressRepository->withArea($address);
        });
    }
}
