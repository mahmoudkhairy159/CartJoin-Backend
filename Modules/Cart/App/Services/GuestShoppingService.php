<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\CoreConfigValue;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Notifications\User\SendUserOtpNotification;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Cart\App\Repositories\CohortClaimFactsRepository;
use Modules\Cart\App\Repositories\GuestShoppingRepository;
use Modules\Cart\App\Support\GuestPurchaseProof;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\Services\StorefrontMaintenance;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;
use Modules\User\App\Repositories\TenantCustomerRepository;
use Modules\User\App\Repositories\UserRepository;

class GuestShoppingService implements GuestShoppingServiceInterface
{
    public function __construct(
        private readonly GuestShoppingRepository $sessions,
        private readonly UserRepository $users,
        private readonly StorefrontSettingsServiceInterface $settings,
        private readonly OtpServiceInterface $otp,
        private readonly CartServiceInterface $carts,
        private readonly StorefrontMaintenance $maintenance,
    ) {}

    public function start(int $tenantId): array
    {
        return DB::transaction(function () use ($tenantId): array {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $this->maintenance->assertAvailable($tenantId);

            // An unregistered buyer preserves the existing finance/stock ownership invariant.
            // It has no password, login identity, JWT, wallet, or account privileges.
            $buyer = $this->users->create([
                'tenant_id' => $tenantId, 'username' => 'guest_'.Str::uuid(),
                'name' => 'Guest', 'is_guest' => 1, 'is_active' => 1,
            ]);
            $token = bin2hex(random_bytes(32));
            $session = $this->sessions->create([
                'tenant_id' => $tenantId, 'user_id' => $buyer->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7),
            ]);

            return ['token' => $token, 'expires_at' => $session->expires_at->toISOString()];
        });
    }

    public function merge(string $token, int $tenantId, int $buyerId): void
    {
        $session = $this->resolve($token, $tenantId);
        $measurement = $this->measurementContext();
        DB::transaction(function () use ($session, $tenantId, $buyerId, $measurement): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $locked = $this->lockActiveGuest($session, $tenantId);
            $guestCart = $this->sessions->cart($tenantId, (int) $locked->user_id);
            if (! $guestCart || $guestCart->expires_at?->isPast()) {
                $this->measureTransition($measurement, $locked, $buyerId, 'merge');

                return;
            }
            $buyerCart = $this->carts->getOrCreateForUser($buyerId, $tenantId);
            $previous = request()->attributes->get('shopping_measurement.suppress_additions', false);
            request()->attributes->set('shopping_measurement.suppress_additions', true);
            try {
                foreach ($guestCart->items as $item) {
                    $this->carts->addItem($buyerCart, (int) $item->variant_id, (int) $item->quantity);
                }
            } finally {
                request()->attributes->set('shopping_measurement.suppress_additions', $previous);
            }
            // A second merge sees an empty source; purchase access is retained until expiry.
            $guestCart->items()->delete();
            $guestCart->forceFill(['purchase_cycle' => (string) Str::uuid(), 'basket_version' => 1])->save();
            $this->carts->recalculate($guestCart);
            $this->measureTransition($measurement, $locked, $buyerId, 'merge');
        }, 3);
    }

    public function resolve(string $token, int $tenantId): GuestShoppingSession
    {
        abort_unless(strlen($token) === 64 && ctype_xdigit($token), 404);

        return $this->sessions->resolve($token, $tenantId) ?? abort(404);
    }

    public function prepareCheckout(GuestShoppingSession $session, array $data): void
    {
        if (($data['payment_method'] ?? '') !== 'cod') {
            throw ValidationException::withMessages(['payment_method' => 'Guest purchases require cash on delivery. Sign in for other payment methods.']);
        }
        if (! $this->settings->get((int) $session->tenant_id)->guest_checkout_enabled) {
            throw ValidationException::withMessages(['guest_checkout' => 'Please sign in to complete this purchase.']);
        }
        // Checkout has already locked the store in its placement transaction.
        $session = $this->lockActiveGuest($session, (int) $session->tenant_id);
        $session->user->update([
            'name' => trim($data['shipping_address']['first_name'].' '.$data['shipping_address']['last_name']),
            'guest_phone' => $data['shipping_address']['phone'],
            'guest_email' => $data['email'] ?? null,
        ]);
    }

    private function lockActiveGuest(GuestShoppingSession $expected, int $tenantId): GuestShoppingSession
    {
        $session = $this->sessions->lockSession((int) $expected->id, $tenantId);
        abort_unless($session->expires_at->isFuture() && hash_equals($session->token_hash, $expected->token_hash)
            && (int) $session->user_id === (int) $expected->user_id, 404);
        $user = $session->user()->where('tenant_id', $tenantId)->where('is_guest', 1)->where('is_active', 1)
            ->where('blocked', 0)->whereNull('deleted_by_user_at')->lockForUpdate()->firstOrFail();

        return $session->setRelation('user', $user);
    }

    private function matchesTrackingPhone(Order $order, string $phone): bool
    {
        if ($order->addresses->count() !== 1 || PhoneNormalizer::normalizePhone($order->addresses->first()->phone) !== $phone) {
            return false;
        }
        // Older guest orders may predate invoicing or the contact fingerprint.
        if ($order->invoice_id === null) {
            return true;
        }
        $invoice = $order->invoice;
        if (! $invoice || (int) $invoice->user_id !== (int) $order->user_id) {
            return false;
        }

        return $invoice->guest_claim_phone_hash === null || hash_equals($invoice->guest_claim_phone_hash,
            GuestPurchaseProof::fingerprint((int) $order->tenant_id, (int) $invoice->id, $phone));
    }

    public function requestTrackingCode(int $tenantId, string $orderNumber, string $phone): void
    {
        abort_unless(CoreConfigValue::bool('auth_user_sms_otp_enabled'), 503);
        $order = $this->sessions->guestOrder($tenantId, $orderNumber);
        $target = PhoneNormalizer::normalizePhone($phone);
        if (! $order || ! $target || ! $this->matchesTrackingPhone($order, $target)) {
            return;
        }
        $issued = $this->otp->issueOtp((int) $order->user_id, OtpPurpose::GuestOrderTracking->value, GuestPurchaseProof::trackingTarget($tenantId, (int) $order->id, $target));
        if ($issued) {
            $order->user->notify(new SendUserOtpNotification($issued->code, $target, $issued->validForMinutes));
        }
    }

    public function trackOrder(int $tenantId, string $orderNumber, string $phone, string $code): array
    {
        $order = $this->sessions->guestOrder($tenantId, $orderNumber);
        $target = PhoneNormalizer::normalizePhone($phone);
        abort_unless($order && $target && $this->matchesTrackingPhone($order, $target)
            && $this->otp->verifyOtp((int) $order->user_id, $code, OtpPurpose::GuestOrderTracking->value, GuestPurchaseProof::trackingTarget($tenantId, (int) $order->id, $target)), 404);

        return [
            'order_number' => $order->order_number,
            'status' => $order->status->label(),
            'shipments' => $this->sessions->shipmentStatuses($tenantId, (int) $order->id),
        ];
    }

    public function requestClaim(GuestShoppingSession $session, ?int $invoiceId = null): void
    {
        $tenantId = (int) $session->tenant_id;
        $guestId = (int) $session->user_id;
        $purchase = $this->sessions->purchase($tenantId, $guestId, $invoiceId) ?? abort(404);
        $phone = $this->purchasePhone($purchase, $guestId);
        if (! CoreConfigValue::bool('auth_user_sms_otp_enabled')) {
            abort(503, 'Phone verification is temporarily unavailable.');
        }
        $target = GuestPurchaseProof::otpTarget($tenantId, (int) $purchase->id, $phone);
        $issued = $this->otp->issueOtp($guestId, OtpPurpose::GuestPurchaseClaim->value, $target);
        if (! $issued) {
            abort(429, 'Please wait before requesting another verification code.');
        }
        $session->user->notify(new SendUserOtpNotification($issued->code, $phone, $issued->validForMinutes));
    }

    public function claim(GuestShoppingSession $session, array $data): array
    {
        $tenantId = (int) $session->tenant_id;
        $guestId = (int) $session->user_id;
        $invoiceId = isset($data['invoice_id']) ? (int) $data['invoice_id'] : null;
        $purchase = $this->sessions->purchase($tenantId, $guestId, $invoiceId) ?? abort(404);
        $phone = $this->purchasePhone($purchase, $guestId);
        $target = GuestPurchaseProof::otpTarget($tenantId, (int) $purchase->id, $phone);
        $code = (string) $data['code'];
        // Failed guesses must persist their attempt counter even when the claim is rejected.
        if (! $this->otp->checkOtp($guestId, $code, OtpPurpose::GuestPurchaseClaim->value, $target)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }
        $measurement = $this->measurementContext();

        return DB::transaction(function () use ($session, $tenantId, $guestId, $data, $phone, $target, $code, $purchase, $measurement): array {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $locked = $this->lockActiveGuest($session, $tenantId);
            $guest = $locked->user;
            $invoice = $this->sessions->purchase($tenantId, $guestId, (int) $purchase->id, lock: true) ?? abort(404);
            abort_unless($this->purchasePhone($invoice, $guestId) === $phone, 409);
            $retainAccess = $this->sessions->hasOtherPurchases($tenantId, $guestId, (int) $invoice->id);
            $buyer = $this->sessions->registeredBuyer($phone);
            abort_if($buyer && ($buyer->blocked || ! $buyer->is_active || $buyer->deleted_by_user_at !== null), 403);
            abort_if($buyer && ! $this->sessions->buyerCanAccessStore($tenantId, (int) $buyer->id), 404);
            if (! $buyer && empty($data['password'])) {
                throw ValidationException::withMessages(['password' => 'Choose a password to create your account.']);
            }
            if (! $this->otp->verifyOtp($guestId, $code, OtpPurpose::GuestPurchaseClaim->value, $target)) {
                throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
            }
            if (! $buyer) {
                $address = $invoice->orders->first()->addresses->first();
                $account = [
                    'tenant_id' => $tenantId,
                    'name' => trim($address->first_name.' '.$address->last_name) ?: 'Guest',
                    'phone' => $phone,
                    'is_guest' => 0,
                    'is_active' => 1,
                    'phone_verified_at' => now(),
                    'verified_at' => now(),
                    'password' => $data['password'],
                ];
                if ($retainAccess) {
                    $buyer = $this->users->create($account);
                } else {
                    $guest->update($account + ['guest_phone' => null, 'guest_email' => null]);
                    $buyer = $guest;
                }
            }
            $buyerId = (int) $buyer->id;
            $claimFacts = app(CohortClaimFactsRepository::class);
            $canRebindJourney = ! $retainAccess && ! $claimFacts->hasGuestClaim($tenantId, $guestId);
            $claimFacts->retain($tenantId, $guestId, $buyerId, $invoice->orders->modelKeys());
            if ($buyerId !== $guestId) {
                $this->sessions->transferPurchase($invoice, $tenantId, $guestId, $buyerId);
            }
            app(TenantContextInterface::class)->central(fn () => app(TenantCustomerRepository::class)
                ->ensureRelationship($tenantId, $buyerId));
            if ($canRebindJourney) {
                $this->measureTransition($measurement, $locked, $buyerId, 'claim');
            }
            if (! $retainAccess) {
                $this->sessions->revoke($tenantId, $guestId);
            }

            return ['claimed' => true, 'guest_access_retained' => $retainAccess];
        }, 3);
    }

    private function purchasePhone(Invoice $invoice, int $guestId): string
    {
        // Legacy purchases can use their original order snapshots when every
        // child has one shipping address and all destinations agree.
        abort_if($invoice->orders->isEmpty(), 404);
        $phones = $invoice->orders->map(function ($order) use ($guestId) {
            abort_unless((int) $order->user_id === $guestId && $order->is_guest_checkout && $order->addresses->count() === 1, 404);

            return PhoneNormalizer::normalizePhone($order->addresses->first()->phone);
        })->uniqueStrict();
        $phone = $phones->first();
        abort_unless($phones->count() === 1 && $phone !== null, 404);
        $fingerprint = $invoice->guest_claim_phone_hash;
        abort_if($fingerprint !== null && ! hash_equals($fingerprint, GuestPurchaseProof::fingerprint((int) $invoice->tenant_id, (int) $invoice->id, $phone)), 404);

        return $phone;
    }

    private function measurementContext(): ?ShoppingJourneyContext
    {
        if (request()->attributes->get('shopping_measurement.disabled', false)
            || ! app()->bound(ShoppingMeasurementRequestContextInterface::class)
            || ! app()->bound(ShoppingFunnelRecorderInterface::class)) {
            return null;
        }
        try {
            $context = app(ShoppingMeasurementRequestContextInterface::class)->forRequest(request());
            ShoppingMeasurementTransaction::assertUsable();

            return $context;
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);

            return null;
        }
    }

    private function measureTransition(?ShoppingJourneyContext $context, GuestShoppingSession $session, int $buyerId, string $operation): void
    {
        if (! $context || $context->tenantId !== (int) $session->tenant_id
            || request()->attributes->get('shopping_measurement.disabled', false)) {
            return;
        }
        try {
            DB::transaction(fn () => app(ShoppingFunnelRecorderInterface::class)->verifiedGuestTransition(
                $context, (int) $session->id, (int) $session->user_id, $buyerId, $operation,
            ));
            ShoppingMeasurementTransaction::assertUsable();
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);
        }
    }
}
