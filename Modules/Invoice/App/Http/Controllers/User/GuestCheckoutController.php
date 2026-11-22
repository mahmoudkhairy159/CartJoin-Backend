<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Http\Requests\User\Checkout\CheckoutRequest;

class GuestCheckoutController extends CheckoutController
{
    protected function guestSession(CheckoutRequest $request): GuestShoppingSession
    {
        return $request->attributes->get('guest.shopping') ?? abort(404);
    }
}
