<?php

declare(strict_types=1);

namespace Modules\Brand\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface BrandServiceInterface extends BaseServiceInterface
{
    public function toggleIsActive(int $id): bool;
}
