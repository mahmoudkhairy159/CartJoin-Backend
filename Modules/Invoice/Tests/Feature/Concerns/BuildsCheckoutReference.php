<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature\Concerns;

use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Invoice\App\Models\CheckoutSession;

trait BuildsCheckoutReference
{
    /** Seed the review independently of preflight, including empty/expired-cart tests. */
    protected function referenceFor(Cart $cart): array
    {
        $session = CheckoutSession::firstOrCreate(['purchase_cycle' => $cart->purchase_cycle], [
            'tenant_id' => $cart->tenant_id, 'user_id' => $cart->user_id, 'cart_id' => $cart->id,
            'public_id' => (string) Str::uuid(), 'basket_version' => $cart->basket_version,
            'expires_at' => now()->addMinutes(30),
        ]);

        return [
            'checkout_id' => $session->public_id,
            'purchase_cycle' => $session->purchase_cycle,
            'basket_version' => $session->basket_version,
        ];
    }

    protected function quotedFields(Cart $cart): array
    {
        $quote = app(CartServiceInterface::class)->estimateShipping($cart, ['country' => 'EG', 'region' => 'Cairo'])[0]['quote'];

        return ['quote_revision' => $quote['revision'], 'tender_revision' => $quote['tender_revision'],
            'wallet_hold_public_id' => null, 'quoted_external_payment_due' => $quote['external_payment_due']];
    }

    protected function checkoutReference(): array
    {
        $cart = Cart::where('tenant_id', $this->tenantId)->where('user_id', $this->userId)->latest('id')->firstOrFail();
        if (! $cart->items()->exists()) {
            $prior = CheckoutSession::where('tenant_id', $this->tenantId)->where('user_id', $this->userId)
                ->where('cart_id', $cart->id)->whereNotNull('confirmed_at')->latest('id')->first();
            if ($prior) {
                return ['checkout_id' => $prior->public_id, 'purchase_cycle' => $prior->purchase_cycle, 'basket_version' => $prior->basket_version];
            }
        }

        return $this->referenceFor($cart);
    }
}
