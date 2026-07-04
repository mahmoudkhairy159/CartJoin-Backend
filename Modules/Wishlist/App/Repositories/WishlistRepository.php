<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Wishlist\App\Models\Wishlist;

class WishlistRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Wishlist::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
