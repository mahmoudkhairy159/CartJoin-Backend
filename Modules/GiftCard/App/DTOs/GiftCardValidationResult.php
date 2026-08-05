<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\DTOs;

final readonly class GiftCardValidationResult
{
    public function __construct(public bool $usable, public ?string $publicId = null, public string $availableAmount = '0.00', public ?string $maskedCode = null) {}

    public function toArray(): array
    {
        return ['usable' => $this->usable, 'public_id' => $this->publicId, 'available_amount' => $this->availableAmount, 'masked_code' => $this->maskedCode];
    }
}
