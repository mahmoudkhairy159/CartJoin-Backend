<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Events\GiftCardReservationReleased;
use Modules\GiftCard\App\Events\GiftCardReserved;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

final class GiftCardReservationService
{
    public function __construct(private GiftCardRepositoryInterface $cards, private GiftCardReservationRepositoryInterface $reservations, private GiftCardPolicyService $policies) {}

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null): GiftCardReservationResult
    {
        $applications = $this->normalizeApplications($tenantId, $applications);

        return DB::transaction(function () use ($tenantId, $currencyId, $payableTotal, $applications, $idempotencyKey, $cartId, $orderId): GiftCardReservationResult {
            $existing = $this->reservations->queryForTenant($tenantId)->where('idempotency_key', 'like', $this->likePrefix($idempotencyKey))->orderBy('id')->get();
            if ($existing->isNotEmpty()) {
                $total = $existing->sum('amount');

                return new GiftCardReservationResult($existing->all(), (string) $total, bcsub($payableTotal, (string) $total, 2));
            }
            $remaining = $payableTotal;
            $created = [];
            foreach ($applications as $index => $application) {
                if (bccomp($remaining, '0.00', 2) <= 0) {
                    break;
                }

                // The row lock serialises concurrent holds on the same card, so the
                // availability read below cannot be overtaken mid-transaction.
                $card = $this->cards->findByPublicId($tenantId, $application->publicId, true);
                if (! $card || $card->currency_id !== $currencyId || $card->lifecycle_status !== GiftCardStatus::ACTIVE || ($card->expires_at && $card->expires_at->isPast())) {
                    throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.unusable')]);
                }

                $active = (string) $this->reservations->queryForTenant($tenantId)->where('gift_card_id', $card->id)->where('status', GiftCardReservationStatus::ACTIVE->value)->sum('amount');
                $available = bcsub((string) $card->current_balance, $active, 2);
                $amount = $this->minimum($application->requestedAmount, $available, $remaining);
                if (bccomp($amount, '0.00', 2) <= 0) {
                    throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.insufficient_balance')]);
                }

                $created[] = GiftCardReservation::query()->create(['tenant_id' => $tenantId, 'gift_card_id' => $card->id, 'currency_id' => $currencyId, 'cart_id' => $cartId, 'order_id' => $orderId, 'amount' => $amount, 'status' => GiftCardReservationStatus::ACTIVE->value, 'idempotency_key' => $idempotencyKey.':'.$index, 'expires_at' => now()->addMinutes($this->ttlMinutes($tenantId))]);
                $remaining = bcsub($remaining, $amount, 2);
            }
            foreach ($created as $reservation) {
                GiftCardReserved::dispatch($tenantId, (string) $reservation->giftCard()->value('public_id'), (string) $reservation->amount, ['reservation_id' => $reservation->id, 'order_id' => $orderId]);
            }

            return new GiftCardReservationResult($created, bcsub($payableTotal, $remaining, 2), $remaining);
        }, 3);
    }

    /**
     * Drop non-application entries, reject the same card applied twice (the
     * order_gift_card_redemptions uniqueness would fail later at consumption),
     * and apply the tenant's stacking / cards-per-order policy.
     *
     * @param  array<int,mixed>  $applications
     * @return array<int,GiftCardApplicationData>
     */
    private function normalizeApplications(int $tenantId, array $applications): array
    {
        $normalized = [];
        $seen = [];
        foreach ($applications as $application) {
            if (! $application instanceof GiftCardApplicationData) {
                continue;
            }
            if (isset($seen[$application->publicId])) {
                throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.duplicate_card_application')]);
            }
            $seen[$application->publicId] = true;
            $normalized[] = $application;
        }
        $policy = $this->policies->get($tenantId, GiftCardType::PURCHASED) ?? $this->policies->get($tenantId, GiftCardType::COMPENSATORY);
        if ($policy !== null && count($normalized) > 1) {
            if (! $policy->stacking_enabled) {
                throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.stacking_disabled')]);
            }
            $maximum = (int) $policy->maximum_cards_per_order;
            if ($maximum > 0 && count($normalized) > $maximum) {
                throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.too_many_cards', ['maximum' => $maximum])]);
            }
        }

        return $normalized;
    }

    private function ttlMinutes(int $tenantId): int
    {
        $policy = $this->policies->get($tenantId, GiftCardType::PURCHASED) ?? $this->policies->get($tenantId, GiftCardType::COMPENSATORY);
        $ttl = (int) ($policy?->reservation_ttl_minutes ?? 0);

        return $ttl > 0 ? $ttl : (int) config('giftcard.reservation_ttl_minutes', 30);
    }

    /** Escape LIKE metacharacters so a caller-supplied key cannot widen the match. */
    private function likePrefix(string $idempotencyKey): string
    {
        return addcslashes($idempotencyKey, '%_\\').':%';
    }

    public function release(int $tenantId, int $reservationId, bool $expired = false): GiftCardReservation
    {
        return DB::transaction(function () use ($tenantId, $reservationId, $expired): GiftCardReservation {
            $snapshot = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->firstOrFail();
            if ($snapshot->order_id !== null) {
                app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, (int) $snapshot->order_id);
                if (app(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, (int) $snapshot->order_id)) {
                    return $snapshot;
                }
            }

            return $this->releaseUnderOrderLocks($tenantId, $reservationId,
                $snapshot->order_id === null ? [] : [(int) $snapshot->order_id], $expired);
        }, 3);
    }

    /** Internal card-expiry path; caller already holds store -> sorted orders. */
    public function releaseUnderOrderLocks(int $tenantId, int $reservationId, array $lockedOrderIds, bool $expired = false): GiftCardReservation
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Gift-card release requires retained order locks.');
        }
        $r = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->lockForUpdate()->firstOrFail();
        if ($r->order_id !== null) {
            if (! in_array((int) $r->order_id, $lockedOrderIds, true)) {
                throw ValidationException::withMessages(['reservation' => __('giftcard::app.reservation_not_active')]);
            }
            if (app(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, (int) $r->order_id)) {
                return $r;
            }
        }
        if ($r->status !== GiftCardReservationStatus::ACTIVE) {
            return $r;
        }
        $r->update(['status' => $expired ? GiftCardReservationStatus::EXPIRED->value : GiftCardReservationStatus::RELEASED->value, 'released_at' => now()]);
        GiftCardReservationReleased::dispatch($tenantId, (string) $r->giftCard()->value('public_id'), (string) $r->amount, ['reservation_id' => $r->id, 'expired' => $expired]);

        return $r;
    }

    public function expireStale(int $tenantId, int $limit = 500): int
    {
        $expired = 0;
        $after = 0;
        do {
            $ids = $this->reservations->queryForTenant($tenantId)->where('status', GiftCardReservationStatus::ACTIVE->value)
                ->where('expires_at', '<=', now())->where('id', '>', $after)->orderBy('id')->limit(max(1, $limit))->pluck('id');
            foreach ($ids as $id) {
                $after = (int) $id;
                $expired += $this->release($tenantId, $after, true)->status === GiftCardReservationStatus::EXPIRED ? 1 : 0;
                if ($expired >= max(1, $limit)) {
                    break 2;
                }
            }
        } while ($ids->isNotEmpty());

        return $expired;
    }

    private function minimum(string ...$amounts): string
    {
        $min = array_shift($amounts) ?? '0.00';
        foreach ($amounts as $amount) {
            if (bccomp($amount, $min, 2) < 0) {
                $min = $amount;
            }
        }

        return $min;
    }
}
