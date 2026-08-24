<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Modules\Area\App\Models\Country;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Keeps `tenant_settings.timezone` derived rather than hand-entered.
 *
 * A tenant's operating timezone is a property of where it ships from, so the
 * only input a client gives is `shipping_origin_country_id`; the IANA zone is
 * copied from that country here. Deriving it in an observer (rather than in
 * the Settings service) means seeders, the tenant-provisioning path and both
 * API surfaces all get the same value without repeating the lookup.
 *
 * Countries with no `timezone` row leave the current value alone — an unknown
 * zone must not silently reset a tenant to UTC.
 */
class TenantSettingObserver
{
    public function saving(TenantSetting $setting): void
    {
        if (! $setting->isDirty('shipping_origin_country_id')) {
            return;
        }

        $countryId = $setting->shipping_origin_country_id;

        if ($countryId === null) {
            return;
        }

        $timezone = Country::query()->whereKey($countryId)->value('timezone');

        if (! empty($timezone)) {
            $setting->timezone = $timezone;
        }
    }
}
