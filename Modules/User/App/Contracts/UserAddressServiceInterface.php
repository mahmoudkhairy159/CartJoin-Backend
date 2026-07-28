<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\User\App\Models\UserAddress;

interface UserAddressServiceInterface
{
    /**
     * Paginated list of the owning customer's addresses.
     *
     * @return LengthAwarePaginator<int, UserAddress>
     */
    public function listForUser(int $userId, array $filters = [], array $with = [], array $selected = ['*'], array $withCount = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Fetch one of the owning customer's addresses. Throws a "not found"
     * exception (mapped to 404 by the controller) when the address is missing
     * or belongs to another user.
     */
    public function findOneForUser(int $userId, int $addressId, array $with = []): UserAddress;

    /**
     * Create a new address for the owning customer.
     */
    public function createForUser(int $userId, array $data): UserAddress;

    /**
     * Update one of the owning customer's addresses.
     */
    public function updateForUser(int $userId, int $addressId, array $data): UserAddress;

    /**
     * Delete one of the owning customer's addresses. Clears the owning user's
     * default shipping/billing pointer in the same transaction when the deleted
     * address was a default (REQ-029-001 edge case).
     */
    public function deleteForUser(int $userId, int $addressId): bool;

    /**
     * Set an address as the customer's default shipping address (REQ-029-002).
     */
    public function setDefaultShipping(int $userId, int $addressId): UserAddress;

    /**
     * Set an address as the customer's default billing address (REQ-029-002).
     */
    public function setDefaultBilling(int $userId, int $addressId): UserAddress;
}
