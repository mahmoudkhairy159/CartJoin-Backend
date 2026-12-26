<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardPolicy;

interface GiftCardPolicyRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function savePolicy(int $tenantId, int $type, array $values): GiftCardPolicy;
}
