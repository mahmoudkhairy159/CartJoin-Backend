<?php

declare(strict_types=1);

namespace Modules\Tax\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Tax\App\Models\Tax;

interface TaxRepositoryInterface extends CrudRepositoryInterface
{
    public function toggleIsActive(int $id): bool;

    public function latestActive(int $tenantId): ?Tax;
}
