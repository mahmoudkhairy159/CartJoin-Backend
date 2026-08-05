<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class OrderGiftCardRedemptionRepository extends TenantScopedRepository implements OrderGiftCardRedemptionRepositoryInterface
{
    public function model(): string
    {
        return OrderGiftCardRedemption::class;
    }
}
