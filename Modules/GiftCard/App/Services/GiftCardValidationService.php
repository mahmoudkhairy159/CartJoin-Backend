<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\DTOs\GiftCardValidationResult;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCard;

final class GiftCardValidationService
{
    public function __construct(
        private GiftCardCodeService $codes,
        private GiftCardSecurityService $security,
        private GiftCardReservationRepositoryInterface $holds,
    ) {}

    public function validate(int $tenantId, int $currencyId, string $rawCode, ?int $userId, string $operation = 'validate'): GiftCardValidationResult
    {
        $ip = request()->ip();
        $this->security->assertProofAllowed($tenantId, $userId, $ip, $operation);

        $card = $this->codes->findProof($tenantId, $rawCode);
        $available = $card && $this->isSpendable($card, $currencyId, $userId) ? $this->available($card) : '0.00';
        $usable = bccomp($available, '0.00', 2) > 0;
        $this->security->recordProof($tenantId, $userId, $ip, $operation, $usable ? 'accepted' : 'rejected', $card?->public_id);

        return $usable
            ? new GiftCardValidationResult(true, (string) $card->public_id, $available, $card->masked_code)
            : new GiftCardValidationResult(false);
    }

    public function isSpendable(GiftCard $card, int $currencyId, ?int $userId): bool
    {
        return $card->legacy_quarantined_at === null
            && $card->lifecycle_status === GiftCardStatus::ACTIVE
            && (int) $card->currency_id === $currencyId
            && ($card->owner_user_id === null || (int) $card->owner_user_id === $userId)
            && ($card->expires_at === null || $card->expires_at->isFuture());
    }

    public function available(GiftCard $card): string
    {
        $reserved = $this->holds->activeAmount($card);
        $available = bcsub((string) $card->current_balance, $reserved, 2);

        return bccomp($available, '0.00', 2) < 0 ? '0.00' : $available;
    }
}
