<?php

declare(strict_types=1);

namespace Modules\Tax\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface TaxRepositoryInterface extends CrudRepositoryInterface
{
    public function toggleIsActive(int $id): bool;
}
