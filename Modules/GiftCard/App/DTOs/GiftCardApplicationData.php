<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\DTOs;

final readonly class GiftCardApplicationData
{
    public function __construct(public string $publicId, public string $requestedAmount) {}
}
