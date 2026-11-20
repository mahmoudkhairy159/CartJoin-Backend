<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Modules\ShippingProvider\App\Models\ShipmentLabel;

final class DhlTrackingPolicy
{
    public static function allows(int $tenantId): bool
    {
        $tenants = array_map('trim', explode(',', (string) config('shippingprovider.dhl.tenants')));

        return $tenantId > 0 && config('shippingprovider.dhl.enabled') && in_array((string) $tenantId, $tenants, true);
    }

    public static function trackingNumber(ShipmentLabel $label): ?string
    {
        $number = strtoupper(trim((string) $label->tracking_number));
        if (str_starts_with((string) $label->getRawOriginal('label_path'), 'shipping-test-labels/')
            || ! preg_match('/^[A-Z0-9][A-Z0-9-]{0,89}$/D', $number)) {
            return null;
        }

        return $number;
    }
}
