<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Wishlist\App\Models\Wishlist;

interface WishlistRepositoryInterface extends CrudRepositoryInterface
{
    public function forBuyer(int $tenantId, int $userId): Wishlist;
}
