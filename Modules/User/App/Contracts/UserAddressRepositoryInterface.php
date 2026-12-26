<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\User\App\Models\UserAddress;

interface UserAddressRepositoryInterface
{
    public function createOne(array $data);

    public function updateOne(array $data, $id);

    public function paginateOwned(int $userId, array $filters, array $with, array $selected, array $withCount, int $perPage): LengthAwarePaginator;

    public function findOwned(int $userId, int $addressId, array $with = []): UserAddress;

    public function lockOwned(int $userId, int $addressId): UserAddress;

    public function withArea(UserAddress $address): UserAddress;

    public function clearDefaults(UserAddress $address): void;
}
