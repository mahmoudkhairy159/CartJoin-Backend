<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCard;

final class GiftCardStateService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
    ) {}

    /**
     * Allowed lifecycle transitions keyed by GiftCardStatus value.
     *
     * Depletion is a balance projection rather than a terminal state: a depleted
     * card may be re-credited back to active, expire, or be cancelled. Expired
     * and cancelled are terminal.
     */
    private const TRANSITIONS = [1 => [2, 6], 2 => [3, 6], 3 => [4, 5, 6, 7], 7 => [3, 4, 5, 6], 4 => [3, 5, 6, 7], 5 => [], 6 => []];

    /** States that still accept tenant financial commands (adjust/suspend/cancel). */
    private const OPERABLE = [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED, GiftCardStatus::SUSPENDED, GiftCardStatus::PENDING_PAYMENT, GiftCardStatus::PENDING_ACTIVATION];

    public function transition(GiftCard $card, GiftCardStatus $to): void
    {
        $from = $card->lifecycle_status instanceof GiftCardStatus ? $card->lifecycle_status->value : (int) $card->lifecycle_status;
        if ($from === $to->value) {
            return;
        }
        if (! in_array($to->value, self::TRANSITIONS[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('giftcard::app.invalid_state_transition')]);
        }
        $timestamp = $to === GiftCardStatus::ACTIVE ? ($card->activated_at ?? now()) : now();
        $this->cards->saveCard($card, ['lifecycle_status' => $to->value, $this->timestampField($to) => $timestamp, 'lock_version' => $card->lock_version + 1]);
    }

    public function status(GiftCard $card): GiftCardStatus
    {
        return $card->lifecycle_status instanceof GiftCardStatus ? $card->lifecycle_status : GiftCardStatus::from((int) $card->lifecycle_status);
    }

    /** Reject commands against terminal (expired/cancelled) cards before any ledger work. */
    public function assertOperable(GiftCard $card): void
    {
        if (! in_array($this->status($card), self::OPERABLE, true)) {
            throw ValidationException::withMessages(['status' => __('giftcard::app.card_not_operable')]);
        }
    }

    private function timestampField(GiftCardStatus $status): string
    {
        return match ($status) {
            GiftCardStatus::ACTIVE => 'activated_at', GiftCardStatus::DEPLETED => 'depleted_at', GiftCardStatus::EXPIRED => 'expired_at', GiftCardStatus::CANCELLED => 'cancelled_at', GiftCardStatus::SUSPENDED => 'suspended_at', default => 'updated_at'
        };
    }
}
