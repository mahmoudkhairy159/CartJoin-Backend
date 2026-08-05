<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\DTOs\GiftCardValidationResult;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;

final class GiftCardValidationService
{
    public function __construct(private GiftCardCodeService $codes, private GiftCardRepositoryInterface $cards) {}

    public function validate(int $tenantId, int $currencyId, string $rawCode, string $actorKey): GiftCardValidationResult
    {
        $this->codes->assertProofAllowed($tenantId, $actorKey);
        $card = $this->cards->findByDigest($tenantId, $this->codes->digest($tenantId, $rawCode));
        if (! $card || $card->lifecycle_status !== GiftCardStatus::ACTIVE || $card->currency_id !== $currencyId || ($card->expires_at && $card->expires_at->isPast())) {
            return new GiftCardValidationResult(false);
        }
        $reserved = $card->reservations()->where('status', GiftCardReservationStatus::ACTIVE->value)->sum('amount');
        $available = bcsub((string) $card->current_balance, (string) $reserved, 2);

        return new GiftCardValidationResult(bccomp($available, '0.00', 2) > 0, (string) $card->public_id, $available, $card->masked_code);
    }
}
