<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface GiftCardPolicyServiceInterface
{
    public function get(int $tenantId, GiftCardType $type): ?GiftCardPolicy;

    public function upsert(int $tenantId, GiftCardType $type, array $data, ?TenantAdmin $actor = null): GiftCardPolicy;
}
