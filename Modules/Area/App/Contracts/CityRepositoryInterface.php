<?php

declare(strict_types=1);

namespace Modules\Area\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface CityRepositoryInterface extends CrudRepositoryInterface
{
    public function toggleIsActive(int $id): bool;
}
