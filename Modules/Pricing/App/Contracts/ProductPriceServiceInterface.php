<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface ProductPriceServiceInterface extends BaseServiceInterface
{
    public function hasPrice(int $id): bool;
}
