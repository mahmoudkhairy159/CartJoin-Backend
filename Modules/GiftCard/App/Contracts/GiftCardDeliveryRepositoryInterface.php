<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardDelivery;

interface GiftCardDeliveryRepositoryInterface
{
    public function stage(GiftCard $card, array $values): GiftCardDelivery;

    public function updateDelivery(GiftCardDelivery $delivery, array $changes): void;

    public function latestLocked(GiftCard $card): ?GiftCardDelivery;

    public function history(int $tenantId, int $cardId): Builder;

    public function cancelPending(GiftCard $card): void;

    public function due(int $tenantId): iterable;

    public function candidate(int $tenantId, string $publicId): ?GiftCardDelivery;

    public function lockDelivery(int $tenantId, int $cardId, int $id, ?string $lease = null): ?GiftCardDelivery;
}
