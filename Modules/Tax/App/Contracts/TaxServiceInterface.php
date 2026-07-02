<?php

declare(strict_types=1);

namespace Modules\Tax\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface TaxServiceInterface extends BaseServiceInterface
{
    /**
     * Toggle the is_active status of a tax.
     */
    public function toggleIsActive(int $id): bool;
}
