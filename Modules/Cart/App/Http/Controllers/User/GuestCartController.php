<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\User;

use Modules\Cart\App\Contracts\CartServiceInterface;

class GuestCartController extends CartController
{
    public function __construct(CartServiceInterface $cartService)
    {
        $this->cartService = $cartService;
        // Authentication is the tenant-bound opaque capability on the guest route group.
    }
}
