<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Invoice\App\Http\Requests\User\Checkout\CheckoutRequest;

class GuestCheckoutController extends CheckoutController
{
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        app(GuestShoppingServiceInterface::class)->prepareCheckout($request->attributes->get('guest.shopping'), $request->validated());

        return parent::checkout($request);
    }
}
