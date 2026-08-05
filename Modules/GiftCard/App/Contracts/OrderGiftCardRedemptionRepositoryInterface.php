<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface OrderGiftCardRedemptionRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;
}
