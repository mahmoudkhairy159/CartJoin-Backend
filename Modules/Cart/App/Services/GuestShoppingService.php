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
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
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
    ) {}

    public function start(int $tenantId): array
    {
        return DB::transaction(function () use ($tenantId): array {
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
            if ($measurement) {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            }
            $locked = $this->sessions->lockSession((int) $session->id, $tenantId);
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
        $session->user->update([
            'name' => trim($data['shipping_address']['first_name'].' '.$data['shipping_address']['last_name']),
            'guest_phone' => $data['shipping_address']['phone'],
            'guest_email' => $data['email'] ?? null,
        ]);
    }

    public function requestTrackingCode(int $tenantId, string $orderNumber, string $phone): void
    {
        abort_unless(CoreConfigValue::bool('auth_user_sms_otp_enabled', (bool) config('user_auth.user.sms_otp_enabled', true)), 503);
        $order = $this->sessions->guestOrder($tenantId, $orderNumber);
        $target = PhoneNormalizer::normalizePhone($phone);
        if (! $order || ! $target || PhoneNormalizer::normalizePhone($order->addresses->first()?->phone) !== $target) {
            return;
        }
        $issued = $this->otp->issueOtp((int) $order->user_id, OtpPurpose::GuestOrderTracking->value, $target);
        if ($issued) {
            $order->user->notify(new SendUserOtpNotification($issued->code, $target, $issued->validForMinutes));
        }
    }

    public function trackOrder(int $tenantId, string $orderNumber, string $phone, string $code): array
    {
        $order = $this->sessions->guestOrder($tenantId, $orderNumber);
        $target = PhoneNormalizer::normalizePhone($phone);
        abort_unless($order && $target && PhoneNormalizer::normalizePhone($order->addresses->first()?->phone) === $target
            && $this->otp->verifyOtp((int) $order->user_id, $code, OtpPurpose::GuestOrderTracking->value, $target), 404);

        return [
            'order_number' => $order->order_number,
            'status' => $order->status->label(),
            'shipments' => $this->sessions->shipmentStatuses($tenantId, (int) $order->id),
        ];
    }

    public function requestClaim(GuestShoppingSession $session): void
    {
        $phone = PhoneNormalizer::normalizePhone($session->user->guest_phone);
        if (! $phone || ! $this->sessions->hasPurchases((int) $session->tenant_id, (int) $session->user_id)) {
            throw ValidationException::withMessages(['phone' => 'Complete a purchase before saving it to an account.']);
        }
        if (! CoreConfigValue::bool('auth_user_sms_otp_enabled', (bool) config('user_auth.user.sms_otp_enabled', true))) {
            abort(503, 'Phone verification is temporarily unavailable.');
        }
        $issued = $this->otp->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, $phone);
        if (! $issued) {
            abort(429, 'Please wait before requesting another verification code.');
        }
        $session->user->notify(new SendUserOtpNotification($issued->code, $phone, $issued->validForMinutes));
    }

    public function claim(GuestShoppingSession $session, array $data): void
    {
        $phone = PhoneNormalizer::normalizePhone($session->user->guest_phone);
        // Failed guesses must persist their attempt counter even when the claim is rejected.
        if (! $phone || ! $this->otp->checkOtp((int) $session->user_id, (string) $data['code'], OtpPurpose::GuestPurchaseClaim->value, $phone)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }
        $measurement = $this->measurementContext();
        DB::transaction(function () use ($session, $data, $phone, $measurement): void {
            if ($measurement) {
                DB::table('tenants')->where('id', $session->tenant_id)->lockForUpdate()->firstOrFail();
            }
            $locked = $this->sessions->lockSession((int) $session->id, (int) $session->tenant_id);
            abort_if($locked->expires_at->isPast(), 404);
            $guest = $locked->user;
            abort_unless($guest->is_guest, 404);
            abort_unless(PhoneNormalizer::normalizePhone($guest->guest_phone) === $phone, 422);
            $buyer = $this->sessions->registeredBuyer($phone, (int) $session->tenant_id);
            if (! $buyer && empty($data['password'])) {
                throw ValidationException::withMessages(['password' => 'Choose a password to create your account.']);
            }
            if (! $this->otp->verifyOtp((int) $session->user_id, (string) $data['code'], OtpPurpose::GuestPurchaseClaim->value, $phone)) {
                throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
            }
            if ($buyer) {
                abort_if($buyer->blocked || ! $buyer->is_active, 403);
                app(CohortClaimFactsRepository::class)->retain((int) $session->tenant_id, (int) $guest->id, (int) $buyer->id);
                $this->sessions->transferPurchases((int) $session->tenant_id, (int) $guest->id, (int) $buyer->id);
            } else {
                if (empty($data['password'])) {
                    throw ValidationException::withMessages(['password' => 'Choose a password to create your account.']);
                }
                app(CohortClaimFactsRepository::class)->retain((int) $session->tenant_id, (int) $guest->id, (int) $guest->id);
                $guest->update(['is_guest' => 0, 'phone' => $phone, 'normalized_phone' => $phone,
                    'phone_verified_at' => now(), 'verified_at' => now(), 'password' => $data['password']]);
            }
            $account = $buyer ?? $guest;
            app(TenantContextInterface::class)->central(fn () => app(TenantCustomerRepository::class)
                ->ensureRelationship((int) $session->tenant_id, (int) $account->id));
            $this->measureTransition($measurement, $locked, (int) $account->id, 'claim');
            $this->sessions->revoke((int) $session->tenant_id, (int) $guest->id);
        }, 3);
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
