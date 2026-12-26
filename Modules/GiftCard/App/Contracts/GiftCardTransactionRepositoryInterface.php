<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardTransaction;

interface GiftCardTransactionRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function lockByKey(int $tenantId, string $key): ?GiftCardTransaction;

    public function appendEntry(int $tenantId, array $attributes): GiftCardTransaction;
}
