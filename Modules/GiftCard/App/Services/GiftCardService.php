<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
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
use Modules\GiftCard\App\Events\GiftCardCancelled;
use Modules\GiftCard\App\Events\GiftCardClaimed;
use Modules\GiftCard\App\Events\GiftCardSuspended;
use Modules\GiftCard\App\Exceptions\GiftCardCaptureException;
use Modules\GiftCard\App\Models\CartGiftCardApplication;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class GiftCardService implements GiftCardCheckoutInterface, GiftCardServiceInterface
{
    public function listOwned(int $tenantId, int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->cards->queryForTenant($tenantId)->where('owner_user_id', $userId)->whereNull('legacy_quarantined_at')->with('currency:id,code')->latest()->paginate(ApiPagination::limit($perPage));
    }

    public function showOwned(int $tenantId, int $userId, string $publicId): GiftCard
    {
        return $this->cards->queryForTenant($tenantId)->where('owner_user_id', $userId)->where('public_id', $publicId)->whereNull('legacy_quarantined_at')->with(['transactions', 'currency:id,code'])->firstOrFail();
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

    public function claim(int $tenantId, int $userId, string $rawCode): GiftCard
    {
        $security = app(GiftCardSecurityService::class);
        $ip = request()->ip();
        $security->assertProofAllowed($tenantId, $userId, $ip, 'claim');

        $card = DB::transaction(function () use ($tenantId, $userId, $rawCode): ?GiftCard {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $card = $this->codes->findProof($tenantId, $rawCode, true);
            if ($card === null || ! $this->isClaimable($card)
                || ($card->owner_user_id !== null && (int) $card->owner_user_id !== $userId)) {
                return null;
            }
            if ($card->owner_user_id === null) {
                if ($this->hasCompetingHolds($card, $userId)) {
                    return null;
                }
                $card->update(['owner_user_id' => $userId, 'claimed_at' => now()]);
                DB::afterCommit(fn () => GiftCardClaimed::dispatch($tenantId, (string) $card->public_id, null, ['owner_user_id' => $userId]));
            }

            return $card->load('currency:id,code');
        }, 3);

        $security->recordProof($tenantId, $userId, $ip, 'claim', $card ? 'accepted' : 'rejected', $card?->public_id);
        if ($card === null) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.code_not_found')]);
        }

        return $card;
    }

    private function hasCompetingHolds(GiftCard $card, int $userId): bool
    {
        $holds = $card->reservations()->where('tenant_id', $card->tenant_id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->lockForUpdate()->pluck('order_id');
        if ($holds->contains(null)) {
            return true;
        }

        return $holds->isNotEmpty()
            && Order::query()->where('tenant_id', $card->tenant_id)->whereIn('id', $holds)
                ->where('user_id', $userId)->count() !== $holds->unique()->count();
    }

    private function isClaimable(GiftCard $card): bool
    {
        return in_array($this->states->status($card), [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED], true)
            && ($card->expires_at === null || $card->expires_at->isFuture());
    }

    public function validate(int $tenantId, string $currencyCode, string $rawCode): GiftCardValidationResult
    {
        $currency = $this->currencies->findByCode($currencyCode);
        $user = auth('user-api')->id();

        return $this->validation->validate($tenantId, (int) $currency->id, $rawCode, $user === null ? null : (int) $user);
    }

    public function reserve(int $tenantId, int $currencyId, string $payableTotal, array $applications, string $idempotencyKey, ?int $cartId = null, ?int $orderId = null, ?int $userId = null): GiftCardReservationResult
    {
        return $this->reservations->reserve($tenantId, $currencyId, $payableTotal, $applications, $idempotencyKey, $cartId, $orderId, $userId);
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
            app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, $orderId);
            // Discover rows without locking them before their cards. Each
            // consume acquires card and reservation in that order.
            $active = GiftCardReservation::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('gift_card_id')->orderBy('id')->get();
            foreach ($active as $reservation) {
                $this->consume($tenantId, (int) $reservation->id, $sourceEventKey.':'.$reservation->id);
            }
            if ($expectedAmount !== null) {
                $captured = OrderGiftCardRedemption::query()->where('tenant_id', $tenantId)
                    ->where('order_id', $orderId)->sum('amount_used');
                if (bccomp((string) $captured, $expectedAmount, 2) !== 0) {
                    throw new GiftCardCaptureException('capture_amount_mismatch');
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
        $this->restorations->restoreRefund($tenantId, $orderId, $refundId, $amount);
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->cards->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')->filter($filters)->latest()->paginate(ApiPagination::limit($perPage));
    }

    public function showForTenant(int $tenantId, string $publicId): GiftCard
    {
        $card = $this->cards->findByPublicId($tenantId, $publicId) ?? abort(404);

        return $this->staffResultForTenant($tenantId, $card);
    }

    public function staffResultForTenant(int $tenantId, GiftCard $card): GiftCard
    {
        abort_unless((int) $card->tenant_id === $tenantId, 404);

        return $this->cards->loadStaffReferences($card);
    }

    public function suspend(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId, $actor, $reason): GiftCard {
            $card = $this->lockForStaff($tenantId, $publicId);
            $this->states->assertOperable($card);
            if ($card->lifecycle_status !== GiftCardStatus::SUSPENDED) {
                $this->states->transition($card, GiftCardStatus::SUSPENDED);
                $this->audit($card, 'suspended', $actor, $reason);
                DB::afterCommit(fn () => GiftCardSuspended::dispatch($tenantId, $publicId));
            }

            return $card->refresh();
        }, 3);
    }

    public function resume(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId, $actor, $reason): GiftCard {
            $card = $this->lockForStaff($tenantId, $publicId);
            $this->assertPurchaseFinanceClear($card);
            abort_unless($card->lifecycle_status === GiftCardStatus::SUSPENDED
                && ($card->expires_at === null || $card->expires_at->isFuture()), 409, __('giftcard::app.card_not_operable'));
            $target = bccomp((string) $card->current_balance, '0.00', 2) > 0 ? GiftCardStatus::ACTIVE : GiftCardStatus::DEPLETED;
            $this->states->transition($card, $target);
            $this->audit($card, 'resumed', $actor, $reason);

            return $card->refresh();
        }, 3);
    }

    public function cancel(int $tenantId, string $publicId, ?TenantAdmin $actor = null, ?string $reason = null): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId, $actor, $reason): GiftCard {
            $card = $this->lockForStaff($tenantId, $publicId);
            $this->assertPurchaseFinanceClear($card);
            if ($card->lifecycle_status === GiftCardStatus::CANCELLED) {
                return $card;
            }
            $this->states->assertOperable($card);
            abort_if($this->activeHolds($card)->isNotEmpty(), 409, __('giftcard::app.active_reservations_block_cancel'));
            if (bccomp((string) $card->current_balance, '0.00', 2) > 0) {
                $this->ledger->append($card, GiftCardTransactionType::CANCELLATION_DEBIT, '-'.(string) $card->current_balance,
                    'cancel:'.$card->public_id.':'.$card->lock_version, metadata: ['reason' => self::safeReason($reason)], actor: $actor, reference: $card);
            }
            $this->states->transition($card, GiftCardStatus::CANCELLED);
            app(GiftCardDeliveryService::class)->cancelPending($card);
            $this->audit($card, 'cancelled', $actor, $reason);
            DB::afterCommit(fn () => GiftCardCancelled::dispatch($tenantId, $publicId));

            return $card->refresh();
        }, 3);
    }

    public function adjust(int $tenantId, string $publicId, string $amount, string $reason, string $idempotencyKey, ?TenantAdmin $actor = null): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $publicId, $amount, $reason, $idempotencyKey, $actor): GiftCard {
            $card = $this->lockForStaff($tenantId, $publicId);
            $this->assertPurchaseFinanceClear($card);
            $reason = self::safeReason($reason);
            $type = bccomp($amount, '0.00', 2) > 0 ? GiftCardTransactionType::ADJUSTMENT_CREDIT : GiftCardTransactionType::ADJUSTMENT_DEBIT;
            $existing = GiftCardTransaction::query()->where('tenant_id', $tenantId)
                ->where('idempotency_key', 'adjust:'.$idempotencyKey)->lockForUpdate()->first();
            if ($existing !== null) {
                abort_if((int) $existing->gift_card_id !== (int) $card->id || bccomp((string) $existing->amount, $amount, 2) !== 0
                    || $existing->entry_type !== $type || ($existing->metadata['reason'] ?? null) !== $reason, 409, __('giftcard::app.adjustment_conflict'));

                return $card;
            }

            $this->states->assertOperable($card);
            abort_unless(in_array($card->lifecycle_status, [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED, GiftCardStatus::SUSPENDED], true)
                && ($card->expires_at === null || $card->expires_at->isFuture()), 409, __('giftcard::app.card_not_operable'));
            if ($type === GiftCardTransactionType::ADJUSTMENT_DEBIT) {
                $reserved = $this->activeHolds($card)->reduce(fn (string $sum, string $amount): string => bcadd($sum, $amount, 2), '0.00');
                abort_if(bccomp(bcadd((string) $card->current_balance, $amount, 2), $reserved, 2) < 0,
                    409, __('giftcard::app.active_reservations_block_adjustment'));
            }
            if ($type === GiftCardTransactionType::ADJUSTMENT_CREDIT) {
                $maximum = $this->policies->active($tenantId, $card->card_type)?->maximum_amount
                    ?? ($card->policy_snapshot['maximum_amount'] ?? '99999999.99');
                abort_if(bccomp(bcadd((string) $card->current_balance, $amount, 2), (string) $maximum, 2) > 0, 422, __('giftcard::app.amount_above_maximum', ['maximum' => $maximum]));
            }
            $this->ledger->append($card, $type, $amount, 'adjust:'.$idempotencyKey, metadata: ['reason' => $reason], actor: $actor, reference: $card);
            $this->audit($card, 'adjusted', $actor, $reason, ['amount' => $amount]);

            return $card->refresh();
        }, 3);
    }

    private function assertPurchaseFinanceClear(GiftCard $card): void
    {
        abort_if(app(GiftCardPurchaseService::class)->financeReviewOpen($card),
            409, __('giftcard::staff.purchase_finance_review'));
    }

    private function lockForStaff(int $tenantId, string $publicId): GiftCard
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();

        return $this->cards->findByPublicId($tenantId, $publicId, true) ?? abort(404);
    }

    private function activeHolds(GiftCard $card): Collection
    {
        return $card->reservations()->where('tenant_id', $card->tenant_id)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)->orderBy('id')->lockForUpdate()->pluck('amount');
    }

    private function audit(GiftCard $card, string $action, ?TenantAdmin $actor, ?string $reason, array $extra = []): void
    {
        $properties = ['public_id' => $card->public_id, 'reason' => self::safeReason($reason)] + $extra;
        app(AuditLogServiceInterface::class)->record('gift_card.'.$action, $card, $properties, $actor);
    }

    public static function safeReason(?string $reason): ?string
    {
        return $reason === null ? null : preg_replace('/\bGC[ -]?(?:[0-9A-F]{6}[ -]?){3}[0-9A-F]{6}\b/i', '[redacted]', trim($reason));
    }

    public function liability(int $tenantId): array
    {
        return $this->liabilities->forTenant($tenantId)->toArray();
    }

    public function reconciliation(int $tenantId): array
    {
        return $this->reconciliations->forTenant($tenantId)->toArray();
    }

    public function platformOverview(?int $tenantId, int $perPage): array
    {
        return $this->liabilities->overview($tenantId, $perPage);
    }

    public function platformReconciliation(?int $tenantId = null): array
    {
        $tenantIds = GiftCard::query()->distinct()->pluck('tenant_id');

        if ($tenantId !== null) {
            $tenantIds = $tenantIds->filter(fn ($id) => (int) $id === $tenantId)->values();
        }

        return $tenantIds->flatMap(fn ($tenantId) => $this->reconciliations->forTenant((int) $tenantId)->map(fn ($row) => ['tenant_id' => (int) $tenantId] + $row))->values()->toArray();
    }

    public function applyToCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $rawCode, ?string $requestedAmount = null): array
    {
        $result = $this->validation->validate($tenantId, $currencyId, $rawCode, $userId, 'apply');
        if (! $result->usable) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.unusable')]);
        }
        $card = $this->cards->findByPublicId($tenantId, (string) $result->publicId) ?? abort(404);
        if (! $this->validation->isSpendable($card, $currencyId, $userId)) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.unusable')]);
        }

        return $this->storeApplication($tenantId, $cartId, $currencyId, $card, $requestedAmount, $result->availableAmount);
    }

    public function applyOwnedToCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $publicId, ?string $requestedAmount = null): array
    {
        $card = $this->cards->findByPublicId($tenantId, $publicId);
        abort_unless($card !== null && (int) $card->owner_user_id === $userId, 404);
        if (! $this->validation->isSpendable($card, $currencyId, $userId)) {
            throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.unusable')]);
        }

        return $this->storeApplication($tenantId, $cartId, $currencyId, $card, $requestedAmount, $this->validation->available($card));
    }

    private function storeApplication(int $tenantId, int $cartId, int $currencyId, GiftCard $card, ?string $requestedAmount, string $available): array
    {
        $cards = $this->cartApplications($tenantId, $cartId)->pluck('giftCard')->filter()
            ->reject(fn (GiftCard $existing): bool => $existing->is($card))->push($card)->all();
        $this->policies->assertStacking($tenantId, array_values($cards));
        $amount = $this->useAtMost($requestedAmount ?? $available, $available);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.insufficient_balance')]);
        }
        $application = CartGiftCardApplication::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'cart_id' => $cartId, 'gift_card_id' => $card->id],
            ['currency_id' => $currencyId, 'requested_amount' => $amount],
        );

        return $this->projectApplication($application, $card, $available, $amount);
    }

    public function previewCart(int $tenantId, int $userId, int $cartId, int $currencyId, string $payableTotal): array
    {
        $remaining = bccomp($payableTotal, '0', 2) > 0 ? bcadd($payableTotal, '0', 2) : '0.00';
        $initial = $remaining;
        $applications = [];
        foreach ($this->cartApplications($tenantId, $cartId) as $application) {
            $card = $application->giftCard;
            if (! $card || (int) $card->tenant_id !== $tenantId) {
                continue;
            }
            $available = $this->validation->isSpendable($card, $currencyId, $userId) ? $this->validation->available($card) : '0.00';
            $amount = $this->useAtMost($this->useAtMost((string) $application->requested_amount, $available), $remaining);
            $remaining = bcsub($remaining, $amount, 2);
            $applications[] = $this->projectApplication($application, $card, $available, $amount);
        }

        return ['applications' => $applications, 'gift_card_total' => bcsub($initial, $remaining, 2)];
    }

    private function projectApplication(CartGiftCardApplication $application, GiftCard $card, string $available, string $amount): array
    {
        return [
            'id' => $application->id,
            'public_id' => $card->public_id,
            'masked_code' => $card->masked_code,
            'requested_amount' => $application->requested_amount,
            'available_amount' => $available,
            'amount' => $amount,
        ];
    }

    private function useAtMost(string $amount, string $limit): string
    {
        return bccomp($amount, $limit, 2) > 0 ? $limit : bcadd($amount, '0', 2);
    }

    public function removeFromCart(int $tenantId, int $userId, int $cartId, int $applicationId): void
    {
        CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)->whereKey($applicationId)->firstOrFail()->delete();
    }

    public function clearCartApplications(int $tenantId, int $cartId): void
    {
        CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)->delete();
    }

    public function cartApplications(int $tenantId, int $cartId): Collection
    {
        return CartGiftCardApplication::query()->where('tenant_id', $tenantId)->where('cart_id', $cartId)
            ->with(['giftCard' => fn ($query) => $query->where('tenant_id', $tenantId)])->orderBy('id')->get();
    }

    public function securityAlerts(): array
    {
        return ['quarantined_cards' => GiftCard::query()->whereNotNull('legacy_quarantined_at')->count(), 'raw_code_fields_pending_cleanup' => Schema::hasColumn('gift_cards', 'code')];
    }

    public function requestExport(int $tenantId, int $actorId): string
    {
        return app(GiftCardExportService::class)->queue($tenantId, $actorId);
    }
}
