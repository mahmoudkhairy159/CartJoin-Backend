<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CartItemRepositoryInterface;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Contracts\CartRecoveryRepositoryInterface;
use Modules\Cart\App\Enums\CartRecoveryReason as Reason;
use Modules\Cart\App\Enums\CartRecoveryStatus as Status;
use Modules\Cart\App\Jobs\DeliverCartRecovery;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartRecoveryWork;
use Modules\Inventory\App\Contracts\CheckoutStockReadInterface;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\MarketingTestTransportInterface;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Order\App\Contracts\CartRecoveryPurchaseReadInterface;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\User\App\Enums\PreferredLanguageEnum;

final class CartRecoveryService implements CartRecoveryInterface
{
    use DetectsConcurrencyErrors;

    public function __construct(private readonly CartRecoveryRepositoryInterface $repository, private readonly TenantContextInterface $context,
        private readonly CustomerMarketingConsentInterface $consent, private readonly MarketingTestTransportInterface $transport,
        private readonly CartRecoveryPurchaseReadInterface $purchases, private readonly CartItemRepositoryInterface $items) {}

    private function scope(int $tenantId): void
    {
        abort_unless($this->context->id() === $tenantId, 404);
    }

    public function observeAction(int $tenantId, int $cartId, int $userId): void
    {
        if (! config('cart.recovery_enabled', false) || (int) auth('user-api')->id() !== $userId) {
            return;
        }
        $this->scope($tenantId);
        DB::transaction(function () use ($tenantId, $cartId, $userId): void {
            $this->repository->lockStore($tenantId);
            $cart = $this->repository->cart($tenantId, $cartId);
            if (! $cart || (int) $cart->user_id !== $userId) {
                return;
            }
            $this->repository->markBuyerAction($cart, (bool) config('cart.recovery_source_is_test', true));
        });
    }

    public function scan(int $tenantId): void
    {
        $this->scope($tenantId);
        if (! config('cart.recovery_enabled', false)) {
            return;
        }
        $this->repository->chunkCandidates($tenantId, function ($carts) use ($tenantId): void {
            foreach ($carts as $candidate) {
                DB::transaction(function () use ($tenantId, $candidate): void {
                    $this->repository->lockStore($tenantId);
                    $cart = $this->repository->cart($tenantId, (int) $candidate->id);
                    if (! $cart || ! $cart->buyer_action_at || CarbonImmutable::parse($cart->buyer_action_at)->greaterThan(now()->subHour()) || $this->repository->episode($cart)) {
                        return;
                    }
                    $buyer = $this->repository->buyer((int) $cart->user_id);
                    $this->repository->schedule(['tenant_id' => $tenantId, 'cart_id' => $cart->id, 'user_id' => $cart->user_id,
                        'action_revision' => $cart->buyer_action_revision, 'action_at' => $cart->buyer_action_at,
                        'source_is_test' => $cart->buyer_action_is_test, 'channel' => 2,
                        'cart_fingerprint' => $this->repository->fingerprint($cart), 'contact_fingerprint' => $this->contact($buyer),
                        'consent_notice_version' => CustomerMarketingConsentService::NOTICE_VERSION, 'status' => Status::PENDING->value,
                        'available_at' => now(), 'deadline_at' => CarbonImmutable::parse($cart->buyer_action_at)->addDay()]);
                }, 3);
            }
        });
        // Durable pending rows repair broker dispatch failure. Queue payloads contain IDs only.
        $this->repository->chunkDue($tenantId, function ($rows) use ($tenantId): void {
            foreach ($rows as $row) {
                try {
                    DeliverCartRecovery::dispatch($tenantId, (int) $row->id)->onQueue('default');
                } catch (\Throwable $error) {
                    report(new \RuntimeException('Cart recovery dispatch unavailable: '.$error::class));
                }
            }
        });
    }

    public function deliver(int $tenantId, int $workId): void
    {
        $this->scope($tenantId);
        $snapshot = $this->repository->findWork($tenantId, $workId);
        DB::transaction(function () use ($tenantId, $workId, $snapshot): void {
            $store = $this->repository->lockStore($tenantId);
            $cart = $this->repository->cart($tenantId, (int) $snapshot->cart_id);
            $buyer = $this->repository->buyer((int) $snapshot->user_id);
            $work = $this->repository->findWork($tenantId, $workId, true);
            if (! in_array((int) $work->status, [1, 6], true) || $work->available_at->isFuture()) {
                return;
            }
            if ($work->deadline_at->lessThanOrEqualTo(now())) {
                $this->finish($work, Status::EXPIRED, Reason::DEADLINE);

                return;
            }
            if ((int) $work->attempts >= 3) {
                $this->finish($work, Status::ATTENTION, Reason::ATTEMPT_FAILED);

                return;
            }
            $this->repository->startAttempt($work);
            try {
                $reason = $this->suppression($work, $cart, $buyer, $store);
                if ($reason) {
                    $this->finish($work, Status::SUPPRESSED, $reason);
                    $this->repository->action($tenantId, $workId, 1);

                    return;
                }
                $phone = PhoneNormalizer::normalizePhone((string) $buyer->phone);
                DB::transaction(function () use ($tenantId, $workId, $phone, $work, $buyer): void {
                    $language = PreferredLanguageEnum::tryFrom((int) $buyer->preferable_language)?->code() ?? 'en';
                    if (! $this->transport->accept($tenantId, hash('sha256', 'cart-recovery:'.$tenantId.':'.$workId), $phone, $language)) {
                        throw new \RuntimeException('Test acceptance unavailable');
                    }
                    $this->repository->acceptTest($work);
                    $this->repository->action($tenantId, $workId, 1);
                });
            } catch (\Throwable $error) {
                // A deadlock may have rolled back the entire DB transaction;
                // never continue without the retained store/cart/buyer locks.
                if ($this->causedByConcurrencyError($error)) {
                    throw $error;
                }
                // A nested acceptance rollback must not leave accepted fields in memory.
                $work = $this->repository->findWork($tenantId, $workId, true);
                $this->repository->action($tenantId, $workId, 1, error: $error::class);
                $this->repository->recordFailure(
                    $work,
                    (int) $work->attempts >= 3 ? Status::ATTENTION : Status::RETRY,
                    now()->addMinutes(5 * (int) $work->attempts),
                );
            }
        }, 3);
    }

    private function suppression(CartRecoveryWork $work, ?Cart $cart, ?object $buyer, ?object $store): ?Reason
    {
        if (! config('cart.recovery_enabled', false)) {
            return Reason::DISABLED;
        }
        if (! $store || ! $store->is_active) {
            return Reason::STORE_INELIGIBLE;
        }
        if (! app(EntitlementServiceInterface::class)->canStartSales((int) $work->tenant_id)
            || app(StorefrontSettingsServiceInterface::class)->get((int) $work->tenant_id)->maintenance_mode) {
            return Reason::STORE_INELIGIBLE;
        }
        if ($work->source_is_test) {
            return Reason::SOURCE_TEST;
        }
        if (! $cart || (int) $cart->user_id !== (int) $work->user_id) {
            return Reason::CART_MISSING;
        }
        if ((int) $cart->buyer_action_revision !== (int) $work->action_revision || $this->repository->fingerprint($cart) !== $work->cart_fingerprint) {
            return Reason::CART_CHANGED;
        }
        $items = $this->items->lines($cart, withProducts: true);
        if ($items->isEmpty()) {
            return Reason::CART_EMPTY;
        }
        if ($cart->isExpired()) {
            return Reason::CART_EXPIRED;
        }
        if (app()->bound(VendorOfferVisibilityInterface::class)) {
            $productIds = $items->pluck('variant.product_id')->filter()->unique()->values();
            $visible = $this->items->visibleProductIds((int) $work->tenant_id, $productIds->all(), app(VendorOfferVisibilityInterface::class));
            if (count($visible) !== $productIds->count()) {
                return Reason::CART_UNAVAILABLE;
            }
        }
        foreach ($items as $item) {
            if (! $item->isAvailable() || ! $item->variant->product->published_at
                || $item->variant->product->published_at->isFuture() || bccomp((string) $item->variant->price, '0', 2) <= 0) {
                return Reason::CART_UNAVAILABLE;
            }
            $vendorId = $item->variant->product->vendor_id;
            if ($vendorId !== null && ! app(CommercePolicyInterface::class)->canSellVendor((int) $work->tenant_id, (int) $vendorId)) {
                return Reason::CART_UNAVAILABLE;
            }
            if (! app(CheckoutStockReadInterface::class)->available((int) $work->tenant_id, (int) $item->variant_id, (int) $item->quantity)) {
                return Reason::CART_UNAVAILABLE;
            }
        }
        if (! $buyer || $buyer->is_guest || ! $buyer->is_active || $buyer->blocked || $buyer->deleted_by_user_at !== null) {
            return Reason::ACCOUNT_INELIGIBLE;
        }
        if (! $this->repository->related((int) $work->tenant_id, (int) $work->user_id)) {
            return Reason::RELATIONSHIP_INELIGIBLE;
        }
        if ($work->consent_notice_version !== CustomerMarketingConsentService::NOTICE_VERSION) {
            return Reason::NOTICE_CHANGED;
        }
        if (! $this->consent->allows((int) $work->tenant_id, (int) $work->user_id, 'cart_recovery', (int) $work->channel === 2 ? 'sms' : 'email')) {
            return Reason::CONSENT_MISSING;
        }
        if ((int) $work->channel !== 2 || ! $buyer->phone_verified_at || ! $this->contact($buyer)) {
            return Reason::CONTACT_UNVERIFIED;
        }
        if ($this->contact($buyer) !== $work->contact_fingerprint) {
            return Reason::CONTACT_CHANGED;
        }
        if ($this->purchases->hasAfter((int) $work->tenant_id, (int) $work->user_id, $work->action_at)) {
            return Reason::PURCHASE_OBSERVED;
        }
        if ($this->repository->acceptedRecently((int) $work->tenant_id, (int) $work->user_id)) {
            return Reason::FREQUENCY_LIMIT;
        }
        if (! $this->transport->available()) {
            return Reason::TRANSPORT_UNAVAILABLE;
        }

        return null;
    }

    private function contact(?object $buyer): ?string
    {
        $phone = $buyer ? PhoneNormalizer::normalizePhone((string) $buyer->phone) : null;

        return $phone ? hash_hmac('sha256', $phone, (string) config('app.key')) : null;
    }

    private function finish(CartRecoveryWork $work, Status $status, Reason $reason): void
    {
        $this->repository->markOutcome($work, $status, $reason);
    }

    public function retry(int $tenantId, int $workId, int $actorId, string $reason): void
    {
        $this->scope($tenantId);
        abort_unless(trim($reason) !== '' && mb_strlen($reason) <= 500, 422);
        DB::transaction(function () use ($tenantId, $workId, $actorId, $reason): void {
            $this->repository->lockStore($tenantId);
            $work = $this->repository->findWork($tenantId, $workId, true);
            abort_unless((int) $work->status === Status::RETRY->value && (int) $work->attempts < 3 && $work->deadline_at->isFuture(), 409);
            $this->repository->action($tenantId, $workId, 2, $actorId, $reason);
            $this->repository->retryNow($work);
        });
        // Dispatcher repair occurs in the scheduled scan as well.
        try {
            DeliverCartRecovery::dispatch($tenantId, $workId)->onQueue('default');
        } catch (\Throwable $error) {
            report(new \RuntimeException('Cart recovery retry dispatch unavailable: '.$error::class));
        }
    }

    public function listing(int $tenantId, int $perPage = 20): LengthAwarePaginator
    {
        $this->scope($tenantId);

        return $this->repository->listing($tenantId, max(1, min(100, $perPage)));
    }
}
