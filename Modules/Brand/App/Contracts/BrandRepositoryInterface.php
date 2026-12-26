<?php

declare(strict_types=1);

namespace Modules\Brand\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface BrandRepositoryInterface extends CrudRepositoryInterface
{
    public function toggleIsActive(int $id): bool;
}
