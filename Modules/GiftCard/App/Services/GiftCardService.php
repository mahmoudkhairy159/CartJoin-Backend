<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;
use Modules\GiftCard\App\DTOs\GiftCardValidationResult;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Events\GiftCardCancelled;
use Modules\GiftCard\App\Events\GiftCardClaimed;
use Modules\GiftCard\App\Events\GiftCardSuspended;
use Modules\GiftCard\App\Jobs\ExportGiftCardsJob;
use Modules\GiftCard\App\Models\CartGiftCardApplication;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;

final class GiftCardService implements GiftCardCheckoutInterface, GiftCardServiceInterface
{
    public function listOwned(int $tenantId, int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->cards->queryForTenant($tenantId)->where('owner_user_id', $userId)->whereNull('legacy_quarantined_at')->latest()->paginate($perPage);
    }

    public function showOwned(int $tenantId, int $userId, string $publicId): GiftCard
    {
        return $this->cards->queryForTenant($tenantId)->where('owner_user_id', $userId)->where('public_id', $publicId)->whereNull('legacy_quarantined_at')->with('transactions')->firstOrFail();
    }

    public function __construct(private GiftCardIssuanceService $issuance, private GiftCardValidationService $validation, private GiftCardReservationService $reservations, private GiftCardRedemptionService $redemptions, private GiftCardRestorationService $restorations, private GiftCardCodeService $codes, private GiftCardRepositoryInterface $cards, private CurrencyServiceInterface $currencies, private GiftCardStateService $states, private GiftCardLedgerService $ledger, private GiftCardLiabilityService $liabilities, private GiftCardReconciliationService $reconciliations, private GiftCardPolicyService $policies) {}

    public function issueCompensatory(int $tenantId, IssueGiftCardData $data): GiftCard
    {
        return $this->issuance->issueCompensatory($tenantId, $data);
    }

    public function activatePurchased(int $tenantId, string $sourceEventKey): GiftCard
    {
        return $this->issuance->activatePurchased($tenantId, $sourceEventKey);
    }

    /**
     * Claim is possession-proof plus authentication. Missing, foreign-tenant and
     * unusable cards all return the same 404 so a code cannot be probed for state.
     */
    public function claim(int $tenantId, int $userId, string $rawCode): GiftCard
    {
        // Unknown / unclaimable codes answer with the validation envelope so
        // the storefront can show a human message — a bare abort(404) ships an
        // empty message the UI cannot act on.
        $notFound = fn (): ValidationException => ValidationException::withMessages([
            'code' => __('giftcard::app.code_not_found'),
        ]);

        $card = $this->cards->findByDigest($tenantId, $this->codes->digest($tenantId, $rawCode), true);
        if ($card === null) {
            throw $notFound();
        }
        if (! $this->isClaimable($card)) {
            throw $notFound();
        }
        if ($card->owner_user_id !== null && $card->owner_user_id !== $userId) {
            throw $notFound();
        }
        if ($card->owner_user_id === null) {
            $card->update(['owner_user_id' => $userId, 'claimed_at' => now()]);
            GiftCardClaimed::dispatch($tenantId, (string) $card->public_id, null, ['owner_user_id' => $userId]);
        }

        return $card->refresh();
    }

    private function isClaimable(GiftCard $card): bool
    {
        return in_array($this->states->status($card), [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED, GiftCardStatus::PENDING_PAYMENT, GiftCardStatus::PENDING_ACTIVATION], true) && ! ($card->expires_at && $card->expires_at->isPast());
    }

    public function validate(int $tenantId, string $currencyCode, string $rawCode): GiftCardValidationResult
    {
        $currency = $this->currencies->findByCode($currencyCode);

        return $this->validation->validate($tenantId, (int) $currency->id, $rawCode, (string) (auth()->id() ?? request()->ip()));
    }

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null): GiftCardReservationResult
    {
        return $this->reservations->reserve($tenantId, $currencyId, $payableTotal, $applications, $idempotencyKey, $cartId, $orderId);
    }

    public function consume(int $tenantId, int $reservationId, string $sourceEventKey): void
    {
        $this->redemptions->consume($tenantId, $reservationId, $sourceEventKey);
    }

    public function release(int $tenantId, int $reservationId, string $sourceEventKey): void
    {
        $this->reservations->release($tenantId, $reservationId);
    }

    public function consumeOrder(int $tenantId, int $orderId, string $sourceEventKey, ?string $expectedAmount = null): void
    {
        DB::transaction(function () use ($tenantId, $orderId, $sourceEventKey, $expectedAmount): void {
            $active = GiftCardReservation::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('id')->get();
            foreach ($active as $reservation) {
                $this->consume($tenantId, (int) $reservation->id, $sourceEventKey.':'.$reservation->id);
            }
            if ($expectedAmount !== null) {
                $captured = OrderGiftCardRedemption::query()->where('tenant_id', $tenantId)
                    ->where('order_id', $orderId)->sum('amount_used');
                if (bccomp((string) $captured, $expectedAmount, 2) !== 0) {
                    throw new \DomainException('Gift card redemptions do not cover the order tender.');
                }
            }
        });
    }

    public function releaseOrder(int $tenantId, int $orderId, string $sourceEventKey): void
    {
        GiftCardReservation::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('id')->get()->each(fn ($reservation) => $this->release($tenantId, (int) $reservation->id, $sourceEventKey.':'.$reservation->id));
    }

    public function restore(int $tenantId, int $redemptionId, string $amount, string $sourceEventKey): void
    {
        $this->restorations->restore($tenantId, $redemptionId, $amount, $sourceEventKey);
    }

    public function restoreRefund(int $tenantId, int $orderId, int $refundId, string $amount): void
    {
        $remaining = $amount;
        OrderGiftCardRedemption::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->orderBy('id')->get()->each(function ($redemption) use ($tenantId, $refundId, &$remaining): void {
            if (bccomp($remaining, '0.00', 2) <= 0) {
                return;
            }
            $available = bcsub((string) $redemption->amount_used, (string) $redemption->restored_amount, 2);
            $restore = bccomp($remaining, $available, 2) > 0 ? $available : $remaining;
            if (bccomp($restore, '0.00', 2) > 0) {
                $this->restore($tenantId, (int) $redemption->id, $restore, 'refund:'.$refundId.':'.$redemption->id);
                $remaining = bcsub($remaining, $restore, 2);
            }
        });
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->cards->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')->filter($filters)->latest()->paginate($perPage);
    }

    public function showForTenant(int $tenantId, string $publicId): GiftCard
    {
        return $this->cards->findByPublicId($tenantId, $publicId) ?? abort(404);
    }

    public function suspend(int $tenantId, string $publicId): GiftCard
    {
        $card = $this->showForTenant($tenantId, $publicId);
        $this->states->assertOperable($card);
        $this->states->transition($card, GiftCardStatus::SUSPENDED);
        GiftCardSuspended::dispatch($tenantId, $publicId);

        return $card->refresh();
    }

    public function cancel(int $tenantId, string $publicId): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId): GiftCard {
            $card = $this->cards->findByPublicId($tenantId, $publicId, true);
            abort_if($card === null, 404);
            $this->states->assertOperable($card);
            // Reservation creators serialize on this card. Reject conservatively
            // without acquiring purchase locks after the instrument lock.
            abort_if(GiftCardReservation::query()->where('tenant_id', $tenantId)->where('gift_card_id', $card->id)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)->exists(), 409, __('giftcard::app.active_reservations_block_cancel'));
            if (bccomp((string) $card->current_balance, '0.00', 2) > 0) {
                $this->ledger->append($card, GiftCardTransactionType::CANCELLATION_DEBIT, '-'.(string) $card->current_balance, 'cancel:'.$card->public_id.':'.$card->lock_version);
            }
            $this->states->transition($card, GiftCardStatus::CANCELLED);
            DB::afterCommit(fn () => GiftCardCancelled::dispatch($tenantId, $publicId));

            return $card->refresh();
        }, 3);
    }

    public function adjust(int $tenantId, string $publicId, string $amount, string $reason, string $idempotencyKey): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId, $amount, $reason, $idempotencyKey): GiftCard {
            $card = $this->cards->findByPublicId($tenantId, $publicId, true);
            abort_if($card === null, 404);
            $this->states->assertOperable($card);
            $type = bccomp($amount, '0.00', 2) >= 0 ? GiftCardTransactionType::ADJUSTMENT_CREDIT : GiftCardTransactionType::ADJUSTMENT_DEBIT;
            $existing = GiftCardTransaction::query()->where('tenant_id', $tenantId)
                ->where('idempotency_key', 'adjust:'.$idempotencyKey)->first();
            if ($existing !== null) {
                abort_if((int) $existing->gift_card_id !== (int) $card->id || bccomp((string) $existing->amount, $amount, 2) !== 0
                    || $existing->entry_type !== $type, 409, __('giftcard::app.adjustment_conflict'));

                return $card->refresh();
            }
            if ($type === GiftCardTransactionType::ADJUSTMENT_DEBIT) {
                $reserved = (string) GiftCardReservation::query()->where('tenant_id', $tenantId)->where('gift_card_id', $card->id)
                    ->where('status', GiftCardReservationStatus::ACTIVE->value)->sum('amount');
                abort_if(bccomp(bcadd((string) $card->current_balance, $amount, 2), $reserved, 2) < 0,
                    409, __('giftcard::app.active_reservations_block_adjustment'));
            }
            $this->ledger->append($card, $type, $amount, 'adjust:'.$idempotencyKey, null, ['reason' => $reason]);

            return $card->refresh();
        }, 3);
    }

    public function liability(int $tenantId): array
    {
        return $this->liabilities->forTenant($tenantId)->toArray();
    }

    public function reconciliation(int $tenantId): array
    {
        return $this->reconciliations->forTenant($tenantId)->toArray();
    }

    public function platformOverview(): array
    {
        return $this->liabilities->overview()->toArray();
    }

    public function platformReconciliation(?int $tenantId = null): array
    {
        $tenantIds = GiftCard::query()->distinct()->pluck('tenant_id');

        if ($tenantId !== null) {
            $tenantIds = $tenantIds->filter(fn ($id) => (int) $id === $tenantId)->values();
        }

        return $tenantIds->flatMap(fn ($tenantId) => $this->reconciliations->forTenant((int) $tenantId)->map(fn ($row) => ['tenant_id' => (int) $tenantId] + $row))->values()->toArray();
    }

    /**
     * Stores only a safe reference to the card plus the requested amount — never
     * the raw code. Stacking limits are enforced here so the customer is told at
     * apply time rather than failing at order placement.
     */
    public function applyToCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $rawCode, string $requestedAmount): array
    {
        $result = $this->validation->validate($tenantId, $currencyId, $rawCode, (string) $userId);
        if (! $result->usable) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.unusable')]);
        }
        $card = $this->cards->findByPublicId($tenantId, (string) $result->publicId) ?? abort(404);
        $this->assertStackingAllowed($tenantId, $cartId, (int) $card->id);
        $amount = bccomp($requestedAmount, $result->availableAmount, 2) > 0 ? $result->availableAmount : $requestedAmount;
        $application = CartGiftCardApplication::query()->updateOrCreate(['tenant_id' => $tenantId, 'cart_id' => $cartId, 'gift_card_id' => $card->id], ['currency_id' => $currencyId, 'requested_amount' => $amount]);

        return ['id' => $application->id, 'public_id' => $card->public_id, 'masked_code' => $card->masked_code, 'requested_amount' => $application->requested_amount, 'available_amount' => $result->availableAmount];
    }

    private function assertStackingAllowed(int $tenantId, int $cartId, int $giftCardId): void
    {
        $policy = $this->policies->get($tenantId, GiftCardType::PURCHASED) ?? $this->policies->get($tenantId, GiftCardType::COMPENSATORY);
        if ($policy === null) {
            return;
        }
        $existing = CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)->where('gift_card_id', '!=', $giftCardId)->count();
        if ($existing === 0) {
            return;
        }
        if (! $policy->stacking_enabled) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.stacking_disabled')]);
        }
        $maximum = (int) $policy->maximum_cards_per_order;
        if ($maximum > 0 && $existing + 1 > $maximum) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.too_many_cards', ['maximum' => $maximum])]);
        }
    }

    public function removeFromCart(int $tenantId, int $userId, int $cartId, int $applicationId): void
    {
        CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)->whereKey($applicationId)->firstOrFail()->delete();
    }

    public function cartApplications(int $tenantId, int $cartId): Collection
    {
        return CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)->with('giftCard')->orderBy('id')->get();
    }

    public function securityAlerts(): array
    {
        return ['quarantined_cards' => GiftCard::query()->whereNotNull('legacy_quarantined_at')->count(), 'raw_code_fields_pending_cleanup' => Schema::hasColumn('gift_cards', 'code')];
    }

    public function requestExport(int $tenantId, int $actorId): string
    {
        $id = (string) Str::uuid();
        ExportGiftCardsJob::dispatch($tenantId, $actorId, $id)->afterCommit();

        return $id;
    }
}
