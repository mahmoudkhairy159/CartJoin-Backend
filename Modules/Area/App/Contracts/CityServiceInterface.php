<?php

declare(strict_types=1);

namespace Modules\Area\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CityServiceInterface extends BaseServiceInterface
{
    public function toggleIsActive(int $id): bool;

    public function getByCountryId(int $countryId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator;

    public function getByStateId(int $stateId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator;
}
