<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\DTOs;

final readonly class IssueGiftCardData
{
    public function __construct(
        public string $amount,
        public int $currencyId,
        public string $idempotencyKey,
        public string $reason,
        public ?int $purchaserUserId = null,
        public ?string $recipientEmail = null,
        public ?string $recipientName = null,
        public ?string $giftMessage = null,
        public ?int $ownerUserId = null,
        public ?int $actorId = null,
        public ?string $deliverAt = null,
    ) {}
}
