<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardTransaction;

final class GiftCardLedgerService
{
    public function __construct(
        private GiftCardStateService $states,
        private GiftCardRepositoryInterface $cards,
        private GiftCardTransactionRepositoryInterface $entries,
    ) {}

    public function append(GiftCard $card, GiftCardTransactionType $type, string $signedAmount, string $idempotencyKey, ?string $sourceEventKey = null, array $metadata = [], ?Model $actor = null, ?Model $reference = null, ?int $reverses = null): GiftCardTransaction
    {
        return DB::transaction(function () use ($card, $type, $signedAmount, $idempotencyKey, $sourceEventKey, $metadata, $actor, $reference, $reverses): GiftCardTransaction {
            $locked = $this->cards->lockedCard((int) $card->tenant_id, (int) $card->id);
            $existing = $this->entries->lockByKey((int) $locked->tenant_id, $idempotencyKey);
            if ($existing) {
                abort_unless(
                    (int) $existing->gift_card_id === (int) $locked->id
                    && (int) $existing->currency_id === (int) $locked->currency_id
                    && $existing->entry_type === $type
                    && bccomp((string) $existing->amount, $signedAmount, 2) === 0
                    && $existing->source_event_key === $sourceEventKey,
                    409,
                    __('giftcard::staff.ledger_conflict'),
                );

                return $existing;
            }
            $positive = in_array($type, [
                GiftCardTransactionType::ACTIVATION_CREDIT,
                GiftCardTransactionType::COMPENSATORY_CREDIT,
                GiftCardTransactionType::RESTORATION_CREDIT,
                GiftCardTransactionType::ADJUSTMENT_CREDIT,
            ], true);
            if (bccomp($signedAmount, '0.00', 2) !== ($positive ? 1 : -1)) {
                throw ValidationException::withMessages(['amount' => __('giftcard::app.invalid_amount')]);
            }
            $before = (string) $locked->current_balance;
            $after = bcadd($before, $signedAmount, 2);
            if (bccomp($after, '0.00', 2) < 0) {
                throw ValidationException::withMessages(['amount' => __('giftcard::app.insufficient_balance')]);
            }
            if (bccomp($after, '99999999.99', 2) > 0) {
                throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_above_maximum', ['maximum' => '99999999.99'])]);
            }
            $transaction = $this->entries->appendEntry((int) $locked->tenant_id, [
                'gift_card_id' => $locked->id,
                'currency_id' => $locked->currency_id,
                'type' => $positive ? 1 : 2,
                'entry_type' => $type->value,
                'amount' => $signedAmount,
                'balance_before' => $before,
                'balance_after' => $after,
                'idempotency_key' => $idempotencyKey,
                'source_event_key' => $sourceEventKey,
                'actor_type' => $actor?->getMorphClass(),
                'actor_id' => $actor?->getKey(),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'reverses_transaction_id' => $reverses,
                'effective_at' => now(),
                'metadata' => $metadata,
            ]);
            $this->cards->saveCard($locked, ['current_balance' => $after, 'lock_version' => $locked->lock_version + 1]);
            $this->projectLifecycle($locked, $after);
            // The caller holds a stale copy of the same row; keep it in sync so a
            // follow-up transition() reads the post-ledger state.
            $card->forceFill($locked->only(['current_balance', 'lifecycle_status', 'depleted_at', 'activated_at', 'lock_version']))->syncOriginal();

            return $transaction;
        }, 3);
    }

    /**
     * Cached balance drives the depleted/active projection. Terminal and pending
     * states are left alone — only an explicit command may move them.
     */
    private function projectLifecycle(GiftCard $card, string $balance): void
    {
        $status = $this->states->status($card);
        $isZero = bccomp($balance, '0.00', 2) === 0;
        if ($status === GiftCardStatus::ACTIVE && $isZero) {
            $this->states->transition($card, GiftCardStatus::DEPLETED);
        } elseif ($status === GiftCardStatus::DEPLETED && ! $isZero) {
            $this->states->transition($card, GiftCardStatus::ACTIVE);
        }
    }
}
