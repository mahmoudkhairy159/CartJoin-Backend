<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Events\GiftCardActivated;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\User\App\Models\TenantCustomer;

final class GiftCardIssuanceService
{
    private const MAX_ISSUANCE_AMOUNT = '99999999.99';

    public function __construct(
        private readonly GiftCardRepositoryInterface $cards,
        private readonly GiftCardCodeService $codes,
        private readonly GiftCardLedgerService $ledger,
        private readonly GiftCardStateService $states,
        private readonly GiftCardDeliveryService $delivery,
        private readonly TenantSettingServiceInterface $settings,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    public function issueCompensatory(int $tenantId, IssueGiftCardData $data): GiftCard
    {
        return $this->issue($tenantId, $data, GiftCardType::COMPENSATORY, GiftCardStatus::ACTIVE);
    }

    public function issuePurchased(int $tenantId, IssueGiftCardData $data, string $purchaseSourceKey, ?int $orderId = null): GiftCard
    {
        return $this->issue($tenantId, $data, GiftCardType::PURCHASED, GiftCardStatus::PENDING_PAYMENT, $purchaseSourceKey, $orderId);
    }

    private function issue(int $tenantId, IssueGiftCardData $data, GiftCardType $type, GiftCardStatus $status, ?string $source = null, ?int $orderId = null): GiftCard
    {
        $fingerprint = hash('sha256', json_encode([
            bcadd($data->amount, '0.00', 2), $data->currencyId, $type->value, $source, $orderId,
            $data->reason, $data->purchaserUserId, $data->ownerUserId, $data->recipientEmail,
            $data->recipientName, $data->giftMessage, $data->deliverAt, $data->actorId,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenantId, $data, $type, $status, $source, $orderId, $fingerprint): GiftCard {
            $this->cards->lockTenant($tenantId);
            $existing = $this->cards->queryForTenant($tenantId)->where('idempotency_key', $data->idempotencyKey)->first();
            if ($existing !== null) {
                abort_unless($existing->issue_fingerprint !== null && hash_equals($existing->issue_fingerprint, $fingerprint), 409, __('giftcard::issuance.replay_conflict'));

                return $existing;
            }

            $policy = $this->assertIssuable($tenantId, $data->currencyId, $type, $data->amount);
            $this->assertRecipient($tenantId, $data);
            $raw = $this->codes->generate();
            $card = $this->cards->createCard($tenantId, [
                'public_id' => (string) Str::uuid(), 'card_type' => $type,
                ...$this->codes->identity($tenantId, $raw),
                'initial_balance' => $data->amount, 'current_balance' => '0.00', 'currency_id' => $data->currencyId,
                'lifecycle_status' => $status, 'purchaser_user_id' => $data->purchaserUserId,
                'owner_user_id' => $data->ownerUserId, 'claimed_at' => $data->ownerUserId === null ? null : now(),
                'purchase_order_id' => $orderId, 'recipient_email' => $data->recipientEmail,
                'recipient_name' => $data->recipientName, 'gift_message' => $data->giftMessage,
                'policy_snapshot' => $policy?->toArray() ?? [], 'idempotency_key' => $data->idempotencyKey,
                'issue_fingerprint' => $fingerprint, 'purchase_source_key' => $source,
                'expires_at' => $status === GiftCardStatus::ACTIVE ? $this->expiryFrom($policy?->expiry_days) : null,
                'activated_at' => $status === GiftCardStatus::ACTIVE ? now() : null,
            ]);
            if ($status === GiftCardStatus::ACTIVE) {
                $key = 'issue:'.$data->idempotencyKey;
                $actor = $data->actorId === null ? null : \Modules\TenantAdmin\App\Models\TenantAdmin::query()
                    ->where('tenant_id', $tenantId)->findOrFail($data->actorId);
                $this->ledger->append(
                    $card, GiftCardTransactionType::COMPENSATORY_CREDIT, $data->amount, $key, $key,
                    ['reason' => $data->reason], actor: $actor,
                );
                if ($data->actorId !== null) {
                    $this->audit->record('gift-card.issued', $card, [
                        'tenant_id' => $tenantId, 'public_id' => $card->public_id, 'amount' => $data->amount,
                        'currency_id' => $data->currencyId, 'actor_id' => $data->actorId,
                    ], $actor);
                }
            }
            if ($data->ownerUserId === null && filled($data->recipientEmail)) {
                $this->delivery->stage($card, $raw, $status === GiftCardStatus::ACTIVE ? now() : null);
            }

            return $card->refresh();
        }, 3);
    }

    private function assertRecipient(int $tenantId, IssueGiftCardData $data): void
    {
        if ($data->ownerUserId !== null) {
            abort_unless(TenantCustomer::query()->where('tenant_id', $tenantId)->where('user_id', $data->ownerUserId)
                ->where('is_active', 1)->where('blocked', 0)->exists(), 404);

            return;
        }
        if (blank($data->recipientEmail)) {
            throw ValidationException::withMessages(['recipient_email' => __('giftcard::issuance.recipient_required')]);
        }
        $this->delivery->assertTransport();
    }

    public function assertIssuable(int $tenantId, int $currencyId, GiftCardType $type, string $amount): ?GiftCardPolicy
    {
        if (bccomp($amount, '0.00', 2) <= 0 || bccomp($amount, self::MAX_ISSUANCE_AMOUNT, 2) > 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.invalid_amount')]);
        }
        $this->activeStoreCurrency($tenantId, $currencyId);

        $policy = $this->activePolicy($tenantId, $type);
        if ($policy === null) {
            return null;
        }
        if ($policy->minimum_amount !== null && bccomp($amount, (string) $policy->minimum_amount, 2) < 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_below_minimum', ['minimum' => $policy->minimum_amount])]);
        }
        if ($policy->maximum_amount !== null && bccomp($amount, (string) $policy->maximum_amount, 2) > 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_above_maximum', ['maximum' => $policy->maximum_amount])]);
        }
        $denominations = $this->denominations($policy);
        if ($denominations !== [] && ! in_array(bcadd($amount, '0', 2), $denominations, true)) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_not_a_denomination')]);
        }

        return $policy;
    }

    public function constrainPurchasableOffers(Builder $query, int $tenantId): Builder
    {
        $currencyId = $this->activeStoreCurrency($tenantId);
        $policy = $this->activePolicy($tenantId, GiftCardType::PURCHASED);
        $denominations = $this->denominations($policy);

        return $query->where('currency_id', $currencyId)
            ->where('amount', '>', '0.00')
            ->where('amount', '<=', self::MAX_ISSUANCE_AMOUNT)
            ->when($policy->minimum_amount !== null, fn (Builder $query) => $query->where('amount', '>=', $policy->minimum_amount))
            ->when($policy->maximum_amount !== null, fn (Builder $query) => $query->where('amount', '<=', $policy->maximum_amount))
            ->when($denominations !== [], fn (Builder $query) => $query->whereIn('amount', $denominations));
    }

    private function activeStoreCurrency(int $tenantId, ?int $expectedCurrencyId = null): int
    {
        $storeCurrencyId = (int) $this->settings->findByTenantId($tenantId)?->currency_id;
        if (($expectedCurrencyId !== null && $expectedCurrencyId !== $storeCurrencyId)
            || ! Currency::query()->whereKey($storeCurrencyId)->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['currency_id' => __('giftcard::issuance.currency')]);
        }

        return $storeCurrencyId;
    }

    private function activePolicy(int $tenantId, GiftCardType $type): ?GiftCardPolicy
    {
        $policy = GiftCardPolicy::query()->where('tenant_id', $tenantId)->where('card_type', $type->value)->first();
        if (($policy !== null && $policy->status !== GiftCardPolicyStatus::ACTIVE) || ($policy === null && $type === GiftCardType::PURCHASED)) {
            throw ValidationException::withMessages(['policy' => __('giftcard::issuance.inactive')]);
        }

        return $policy;
    }

    private function denominations(GiftCardPolicy $policy): array
    {
        return array_map(fn ($value) => bcadd((string) $value, '0', 2), array_filter((array) $policy->denominations, 'is_scalar'));
    }

    public function activatePurchased(int $tenantId, string $sourceEventKey): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $sourceEventKey): GiftCard {
            $card = $this->cards->queryForTenant($tenantId)->where('purchase_source_key', $sourceEventKey)->lockForUpdate()->firstOrFail();
            if ($card->activated_at !== null) {
                return $card;
            }
            $this->states->transition($card, GiftCardStatus::PENDING_ACTIVATION);
            $this->ledger->append($card, GiftCardTransactionType::ACTIVATION_CREDIT, (string) $card->initial_balance, 'activate:'.$sourceEventKey, $sourceEventKey);
            $this->states->transition($card, GiftCardStatus::ACTIVE);
            $card->forceFill(['expires_at' => $this->expiryFrom($card->policy_snapshot['expiry_days'] ?? null)])->save();
            DB::afterCommit(fn () => GiftCardActivated::dispatch($tenantId, (string) $card->public_id, (string) $card->initial_balance));

            return $card->refresh();
        }, 3);
    }

    public function issueReplacement(GiftCard $original, string $amount, int $refundId, int $redemptionId, int $userId): GiftCard
    {
        $tenantId = (int) $original->tenant_id;
        abort_unless(TenantCustomer::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->exists(), 409);
        $key = "replacement:{$refundId}:{$redemptionId}";
        $card = $this->cards->queryForTenant($tenantId)->where('idempotency_key', $key)->first();
        if ($card !== null) {
            abort_unless((int) $card->owner_user_id === $userId && bccomp((string) $card->initial_balance, $amount, 2) === 0, 409);

            return $card;
        }
        $card = $this->cards->createCard($tenantId, [
            'public_id' => (string) Str::uuid(), 'card_type' => GiftCardType::COMPENSATORY,
            'initial_balance' => $amount, 'current_balance' => '0.00', 'currency_id' => $original->currency_id,
            'lifecycle_status' => GiftCardStatus::ACTIVE, 'owner_user_id' => $userId, 'claimed_at' => now(),
            'activated_at' => now(), 'idempotency_key' => $key, 'policy_snapshot' => ['replacement' => true],
        ]);
        $this->ledger->append($card, GiftCardTransactionType::RESTORATION_CREDIT, $amount, $key, $key, [
            'refund_id' => $refundId, 'redemption_id' => $redemptionId, 'original_card_public_id' => $original->public_id,
        ]);

        return $card->refresh();
    }

    private function expiryFrom(mixed $days): ?Carbon
    {
        return (int) $days > 0 ? now()->addDays((int) $days) : null;
    }
}
