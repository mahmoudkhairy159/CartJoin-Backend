<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\CartItem;

class CartItemRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CartItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
