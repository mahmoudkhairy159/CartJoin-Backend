<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\User\App\Contracts\UserAddressServiceInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\User\App\Models\UserAddress;
use Modules\User\App\Repositories\UserAddressRepository;
use Modules\User\App\Repositories\UserRepository;
use Modules\User\App\Traits\ValidatesAddressArea;

class UserAddressService implements UserAddressServiceInterface
{
    use ValidatesAddressArea;

    public function __construct(
        protected UserAddressRepository $userAddressRepository,
        protected UserRepository $userRepository,
    ) {}

    /**
     * Paginated list of the owning customer's addresses. The userId filter is
     * always force-applied so no other customer's addresses can ever be listed.
     *
     * @return LengthAwarePaginator<int, UserAddress>
     */
    public function listForUser(int $userId, array $filters = [], array $with = [], array $selected = ['*'], array $withCount = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->userAddressRepository
            ->getAll(
                array_merge($filters, ['userId' => $userId]),
                $with,
                $selected,
                withCount: $withCount,
            )
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Fetch one of the owning customer's addresses. A foreign or missing id
     * throws a "not found" exception the controller maps to 404 (Principle I).
     */
    public function findOneForUser(int $userId, int $addressId, array $with = []): UserAddress
    {
        $address = $this->userAddressRepository
            ->getAll(['userId' => $userId], $with)
            ->where('id', $addressId)
            ->first();

        if (! $address) {
            throw new ModelNotFoundException(__('basemodule::app.not-found'));
        }

        return $address;
    }

    /**
     * Create a new address for the owning customer. tenant_id is resolved from
     * the user's own record (never the request body) so the address is always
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

        return $created;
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
            $address = $this->userAddressRepository->getAll(['userId' => $userId])
                ->whereKey($addressId)->lockForUpdate()->firstOrFail();
            $current = $address->only(['country_id', 'state_id', 'city_id']);
            $changes = array_intersect_key($data, $current);
            if ($changes !== []) {
                $area = array_replace($current, $changes);
                Validator::make($area, $this->areaRules($area))->validate();
            }

            if (! $this->userAddressRepository->updateOne($data, $addressId)) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            return $address->refresh();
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
        $address = $this->findOneForUser($userId, $addressId);

        return DB::transaction(function () use ($userId, $address): bool {
            $user = $this->userRepository->getOneById($userId);
            $deleted = $address->delete();

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            // Clear the default pointer(s) when the deleted address was a
            // default, so no dangling soft-reference is left on the user.
            $clears = [];
            if ((int) $user?->default_shipping_address_id === (int) $address->id) {
                $clears['default_shipping_address_id'] = null;
            }
            if ((int) $user?->default_billing_address_id === (int) $address->id) {
                $clears['default_billing_address_id'] = null;
            }

            if ($clears) {
                TenantCustomer::query()->where('tenant_id', $address->tenant_id)->where('user_id', $userId)->update($clears);
            }

            return true;
        });
    }

    /**
     * Set an address as the customer's default shipping address. Reuses the
     * model's single-pointer-column mechanism (REQ-029-002).
     */
    public function setDefaultShipping(int $userId, int $addressId): UserAddress
    {
        $address = $this->findOneForUser($userId, $addressId);
        $address->setAsDefaultShipping();

        return $address;
    }

    /**
     * Set an address as the customer's default billing address. Reuses the
     * model's single-pointer-column mechanism (REQ-029-002).
     */
    public function setDefaultBilling(int $userId, int $addressId): UserAddress
    {
        $address = $this->findOneForUser($userId, $addressId);
        $address->setAsDefaultBilling();

        return $address;
    }
}
