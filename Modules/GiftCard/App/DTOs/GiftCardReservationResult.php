<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\DTOs;

final readonly class GiftCardReservationResult
{
    public function __construct(public array $reservations, public string $reservedTotal, public string $externalRemainder) {}
}
