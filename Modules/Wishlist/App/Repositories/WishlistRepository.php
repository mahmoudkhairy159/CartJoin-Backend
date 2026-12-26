<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Wishlist\App\Contracts\WishlistRepositoryInterface;
use Modules\Wishlist\App\Models\Wishlist;

class WishlistRepository extends CustomBaseRepository implements WishlistRepositoryInterface
{
    public function forBuyer(int $tenantId, int $userId): Wishlist
    {
        return Wishlist::firstOrCreate(['user_id' => $userId, 'tenant_id' => $tenantId]);
    }

    public function model(): string
    {
        return Wishlist::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
