<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

final class FulfillmentRollout
{
    public static function automaticFor(int $tenantId): bool
    {
        return $tenantId > 0 && (bool) config('shipping.auto_fulfillment_enabled', false)
            && in_array($tenantId, config('shipping.auto_fulfillment_tenant_ids', []), true);
    }
}
