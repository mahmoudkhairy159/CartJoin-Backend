<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Contracts\CheckoutSessionInterface;
use Modules\Invoice\App\Contracts\CheckoutSessionRepositoryInterface;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\CheckoutSession;
use Modules\Payment\App\Contracts\PaymentOperationInterface;

final class CheckoutSessionService implements CheckoutSessionInterface
{
    public function __construct(
        private readonly CheckoutSessionRepositoryInterface $sessions,
        private readonly CartServiceInterface $carts,
    ) {}

    /** Canonical object order, integer fields and fixed-point money. Never persist the body. */
    public static function fingerprint(array $input): string
    {
        if (array_key_exists('restart', $input)) {
            $input['restart'] = (bool) $input['restart'];
        }
        foreach (['basket_version', 'shipping_method_id'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = (int) $input[$field];
            }
        }
        foreach (['quoted_shipping_cost', 'quoted_external_payment_due'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = bcadd((string) $input[$field], '0', 2);
            }
        }
        foreach (['shipping_address', 'billing_address'] as $field) {
            if (isset($input[$field])) {
                ksort($input[$field]);
            }
        }
        ksort($input);

        return hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
    }

    public function start(int $tenant, int $buyer, ?GuestShoppingSession $guest, string $key, array $input): array
    {
        $hash = self::fingerprint($input);
        $session = $this->sessions->transaction(function () use ($tenant, $buyer, $guest, $key, $hash, $input) {
            $this->sessions->authorize($tenant, $buyer, $guest, true);
            $prior = $this->sessions->binding($tenant, $buyer, CheckoutSessionRepositoryInterface::START, $key, $hash);
            if ($prior) {
                return $prior;
            }
            $session = $this->sessions->lockByCycle($tenant, $buyer, $input['purchase_cycle']);
            if (! $session?->confirmed_at) {
                $cart = $this->sessions->cart($tenant, $buyer, true);
                if (! $cart || $cart->purchase_cycle !== $input['purchase_cycle'] || $cart->basket_version !== (int) $input['basket_version']
                    || ! $cart->items()->exists()) {
                    throw CheckoutValidationException::conflict();
                }
                if ($input['restart'] ?? false) {
                    if (! $session || $session->status($cart) !== 'expired') {
                        throw CheckoutValidationException::conflict();
                    }
                    $cart->forceFill(['purchase_cycle' => (string) Str::uuid(), 'basket_version' => 1])->save();
                    $session = null;
                }
                if (! $session) {
                    $session = CheckoutSession::create([
                        'tenant_id' => $tenant, 'user_id' => $buyer, 'cart_id' => $cart->id,
                        'purchase_cycle' => $cart->purchase_cycle, 'basket_version' => $cart->basket_version,
                        'public_id' => (string) Str::uuid(), 'expires_at' => now()->addMinutes(30),
                    ]);
                } elseif ($session->status($cart) === 'open' && $session->basket_version !== $cart->basket_version) {
                    $session->update(['basket_version' => $cart->basket_version]);
                }
            }
            $this->sessions->remember($session, CheckoutSessionRepositoryInterface::START, $key, $hash);

            return $session;
        });

        return $this->recover($tenant, $buyer, $guest, $session->public_id);
    }

    public function recover(int $tenant, int $buyer, ?GuestShoppingSession $guest, ?string $id = null): array
    {
        $this->sessions->authorize($tenant, $buyer, $guest);
        $cart = $this->sessions->cart($tenant, $buyer);
        $sessions = $this->sessions->history($tenant, $buyer, $id);
        $invoices = $sessions->pluck('invoice')->filter()->values()->all();
        $payments = $invoices && app()->bound(PaymentOperationInterface::class)
            ? app(PaymentOperationInterface::class)->summaries($tenant, $invoices)
            : [];
        $rows = $sessions->map(fn (CheckoutSession $session) => $this->summary($session, $cart, $payments));
        if ($id !== null) {
            return $rows->first();
        }

        return [
            'purchase_cycle' => $cart?->purchase_cycle, 'basket_version' => $cart?->basket_version,
            'checkouts' => $rows->all(),
        ];
    }

    private function summary(CheckoutSession $session, ?Cart $cart, array $payments): array
    {
        $invoice = $session->invoice;
        abort_if($session->confirmed_at && ! $invoice, 404);

        return [
            'checkout_id' => $session->public_id, 'purchase_cycle' => $session->purchase_cycle,
            'basket_version' => $session->basket_version, 'status' => $session->status($cart),
            'created_at' => $session->created_at->toISOString(), 'expires_at' => $session->expires_at->toISOString(),
            'invoice_id' => $invoice?->id, 'invoice_number' => $invoice?->invoice_number,
            'grand_total' => $invoice?->grand_total, 'currency' => $invoice?->currency?->code,
            'order_ids' => $invoice?->orders->modelKeys() ?? [],
            ...($payments[$invoice?->id] ?? ['payment_status' => null, 'can_retry' => false]),
        ];
    }

    public function buyAgain(int $tenant, int $buyer, ?GuestShoppingSession $guest, string $id, string $key, array $input): Cart
    {
        return $this->sessions->transaction(function () use ($tenant, $buyer, $guest, $id, $key, $input) {
            $this->sessions->authorize($tenant, $buyer, $guest, true);
            $hash = self::fingerprint(['checkout_id' => $id] + $input);
            $prior = $this->sessions->binding($tenant, $buyer, CheckoutSessionRepositoryInterface::REPEAT, $key, $hash);
            $session = $this->sessions->lockById($tenant, $buyer, $id, confirmed: true);
            $invoice = $this->sessions->invoice($session, true);
            $cart = $this->sessions->cart($tenant, $buyer, true);
            if ($prior) {
                if (! $cart) {
                    throw CheckoutValidationException::conflict();
                }

                return $this->carts->snapshot($cart);
            }
            if ($cart?->purchase_cycle !== $input['purchase_cycle'] || $cart?->basket_version !== (isset($input['basket_version']) ? (int) $input['basket_version'] : null)
                || $cart?->items()->exists()) {
                throw CheckoutValidationException::conflict();
            }
            $cart ??= $this->carts->getOrCreateForUser($buyer, $tenant);
            $cart->forceFill(['purchase_cycle' => (string) Str::uuid(), 'basket_version' => 1])->save();
            $orders = $invoice->orders()->where('tenant_id', $tenant)->where('user_id', $buyer)->orderBy('id')->get();
            abort_if($orders->isEmpty(), 404);
            foreach ($orders as $order) {
                $cart = $this->carts->repeatOrder($cart, (int) $order->id);
            }
            $this->sessions->remember($session, CheckoutSessionRepositoryInterface::REPEAT, $key, $hash);

            return $cart;
        });
    }
}
