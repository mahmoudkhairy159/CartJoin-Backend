<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CartItemRepositoryInterface;
use Modules\Cart\App\Models\CartItem;

class CartItemRepository extends CustomBaseRepository implements CartItemRepositoryInterface
{
    public function model(): string
    {
        return CartItem::class;
    }

    public function findForBuyer(int $tenantId, int $userId, int $itemId): ?CartItem
    {
        $item = CartItem::query()->whereKey($itemId)->where('tenant_id', $tenantId)
            ->with(['cart' => fn ($cart) => $cart->where('tenant_id', $tenantId)
                ->where('user_id', $userId)->active()])
            ->first();

        return $item?->cart ? $item : null;
    }

    public function lockLine(int $tenantId, int $cartId, int $itemId): ?CartItem
    {
        return CartItem::query()->whereKey($itemId)->where('tenant_id', $tenantId)
            ->where('cart_id', $cartId)->lockForUpdate()->first();
    }

    protected function fileFields(): array
    {
        return [];
    }
}
