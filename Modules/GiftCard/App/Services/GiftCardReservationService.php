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
use Modules\GiftCard\App\Events\GiftCardReservationReleased;
use Modules\GiftCard\App\Events\GiftCardReserved;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

final class GiftCardReservationService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardReservationRepositoryInterface $reservations,
        private GiftCardPolicyService $policies,
        private GiftCardValidationService $validation,
    ) {}

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null, ?int $userId = null): GiftCardReservationResult
    {
        $applications = $this->normalizeApplications($applications);

        return DB::transaction(function () use ($tenantId, $currencyId, $payableTotal, $applications, $idempotencyKey, $cartId, $orderId, $userId): GiftCardReservationResult {
            if ($orderId === null) {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            } else {
                $order = app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, $orderId);
                if ((int) $order->currency_id !== $currencyId || ($userId !== null && (int) $order->user_id !== $userId)) {
                    throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.unusable')]);
                }
                $userId = $order->user_id === null ? null : (int) $order->user_id;
            }

            $operations = DB::table('gift_card_reservation_operations')->where('tenant_id', $tenantId);
            $fingerprint = hash('sha256', json_encode([$currencyId, bcadd($payableTotal, '0', 2), $applications, $cartId, $orderId, $userId], JSON_THROW_ON_ERROR));
            $existing = (clone $operations)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, __('giftcard::staff.reservation_conflict'));

                return $this->replay($tenantId, $payableTotal, (int) $existing->id);
            }

            // Older holds have no operation id. Only bind historical holds with
            // the exact original scope and a card present in this request.
            $legacy = $this->reservations->queryForTenant($tenantId)->whereNull('reservation_operation_id')
                ->where('idempotency_key', 'like', $this->likePrefix($idempotencyKey))->lockForUpdate()->get()
                ->filter(fn (GiftCardReservation $hold): bool => preg_match('/^'.preg_quote($idempotencyKey, '/').':\d+$/D', $hold->idempotency_key) === 1)->values();
            $cards = [];
            $publicIds = array_map(fn (GiftCardApplicationData $item): string => $item->publicId, $applications);
            $lockedCards = $this->cards->queryForTenant($tenantId)->whereIn('public_id', $publicIds)
                ->whereNull('legacy_quarantined_at')->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
            foreach ($applications as $index => $application) {
                $card = $lockedCards->get($application->publicId);
                if ($card === null || ! $this->validation->isSpendable($card, $currencyId, $userId)) {
                    // Depleted cards can make a progressively split checkout
                    // contribution zero after funding another child order.
                    if ($card?->lifecycle_status === GiftCardStatus::DEPLETED && (int) $card->currency_id === $currencyId
                        && ($card->owner_user_id === null || (int) $card->owner_user_id === $userId)
                        && ($card->expires_at === null || $card->expires_at->isFuture())) {
                        continue;
                    }
                    throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.unusable')]);
                }
                $cards[$index] = $card;
            }

            if ($legacy->isNotEmpty()) {
                foreach ($legacy as $hold) {
                    $index = (int) substr($hold->idempotency_key, strlen($idempotencyKey) + 1);
                    abort_unless(
                        (int) $hold->currency_id === $currencyId && (int) $hold->order_id === (int) $orderId
                        && (int) $hold->cart_id === (int) $cartId && (int) ($cards[$index]->id ?? 0) === (int) $hold->gift_card_id
                        && bccomp($applications[$index]->requestedAmount, (string) $hold->amount, 2) >= 0,
                        409,
                        __('giftcard::staff.reservation_conflict'),
                    );
                }
            }

            $operationId = $operations->insertGetId(['tenant_id' => $tenantId, 'idempotency_key' => $idempotencyKey, 'fingerprint' => $fingerprint]);
            if ($legacy->isNotEmpty()) {
                $this->reservations->queryForTenant($tenantId)->whereIn('id', $legacy->modelKeys())
                    ->update(['reservation_operation_id' => $operationId]);

                return $this->replay($tenantId, $payableTotal, $operationId);
            }

            $this->policies->assertStacking($tenantId, array_values($cards));
            $remaining = $payableTotal;
            $created = [];
            foreach ($cards as $index => $card) {
                if (bccomp($remaining, '0.00', 2) <= 0) {
                    break;
                }

                $holds = $this->reservations->queryForTenant($tenantId)->where('gift_card_id', $card->id)
                    ->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('id')->lockForUpdate()->pluck('amount');
                $active = $holds->reduce(fn (string $held, string $amount): string => bcadd($held, $amount, 2), '0.00');
                $available = bcsub((string) $card->current_balance, $active, 2);
                $amount = $this->minimum($applications[$index]->requestedAmount, $available, $remaining);
                if (bccomp($amount, '0.00', 2) <= 0) {
                    continue;
                }

                $ttl = (int) ($this->policies->active($tenantId, $card->card_type)?->reservation_ttl_minutes
                    ?? ($card->policy_snapshot['reservation_ttl_minutes'] ?? config('giftcard.reservation_ttl_minutes', 30)));
                $expiresAt = now()->addMinutes(max(1, $ttl));
                if ($card->expires_at?->lessThan($expiresAt)) {
                    $expiresAt = $card->expires_at;
                }
                $reservation = GiftCardReservation::query()->create([
                    'tenant_id' => $tenantId,
                    'gift_card_id' => $card->id,
                    'currency_id' => $currencyId,
                    'cart_id' => $cartId,
                    'order_id' => $orderId,
                    'reservation_operation_id' => $operationId,
                    'amount' => $amount,
                    'status' => GiftCardReservationStatus::ACTIVE->value,
                    'idempotency_key' => $idempotencyKey.':'.$index,
                    'expires_at' => $expiresAt,
                ]);
                $created[] = $reservation;
                $remaining = bcsub($remaining, $amount, 2);
                DB::afterCommit(fn () => GiftCardReserved::dispatch($tenantId, (string) $card->public_id, $amount, ['reservation_id' => $reservation->id, 'order_id' => $orderId]));
            }

            return new GiftCardReservationResult($created, bcsub($payableTotal, $remaining, 2), $remaining);
        }, 3);
    }

    private function replay(int $tenantId, string $payableTotal, int $operationId): GiftCardReservationResult
    {
        $holds = $this->reservations->queryForTenant($tenantId)
            ->where('reservation_operation_id', $operationId)->orderBy('id')->lockForUpdate()->get();
        $total = $holds->reduce(fn (string $sum, GiftCardReservation $hold): string => bcadd($sum, (string) $hold->amount, 2), '0.00');
        abort_if(bccomp($total, $payableTotal, 2) > 0, 409, __('giftcard::staff.reservation_conflict'));

        return new GiftCardReservationResult($holds->all(), $total, bcsub($payableTotal, $total, 2));
    }

    /** @return list<GiftCardApplicationData> */
    private function normalizeApplications(array $applications): array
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
            $normalized[] = new GiftCardApplicationData($application->publicId, bcadd($application->requestedAmount, '0', 2));
        }

        return $normalized;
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
