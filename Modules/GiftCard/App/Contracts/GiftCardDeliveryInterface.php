<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

interface GiftCardDeliveryInterface
{
    public function history(int $tenantId, string $publicId): array;

    public function reissue(int $tenantId, string $publicId, int $actorId, string $reason): array;
}
