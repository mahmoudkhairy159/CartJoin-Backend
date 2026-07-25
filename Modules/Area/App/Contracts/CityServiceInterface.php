<?php

declare(strict_types=1);

namespace Modules\Area\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CityServiceInterface extends BaseServiceInterface, ScopedByCountryInterface, ScopedByStateInterface
{
    public function toggleIsActive(int $id): bool;
}
