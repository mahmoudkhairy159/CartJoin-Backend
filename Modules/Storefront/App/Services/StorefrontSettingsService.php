<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Storefront\App\Repositories\StorefrontSettingsRepository;

/**
 * Storefront-wide configuration for one tenant (REQ-073-001 / 002).
 *
 * Each tenant has exactly one settings row (`unique(tenant_id)`). `get()`
 * upserts a default row on first access; `update()` persists announcement bar,
 * maintenance mode/message, cookie consent, copyright, social links, branding,
 * custom CSS, and the `home_config` layout. A `tenant_id` in the payload is
 * always ignored — it is resolved from context by the caller.
 */
class StorefrontSettingsService implements StorefrontSettingsServiceInterface
{
    public function __construct(
        protected StorefrontSettingsRepository $settingsRepository,
    ) {}

    public function get(int $tenantId): StorefrontSettings
    {
        $existing = $this->settingsRepository->findByTenantId($tenantId);

        if ($existing !== null) {
            return $existing;
        }

        return $this->settingsRepository->createForTenant($tenantId);
    }

    public function update(array $data, int $tenantId): StorefrontSettings
    {
        // A body-supplied tenant_id is never honoured (Principle I).
        unset($data['tenant_id']);

        // Booleans arrive as true/false (JSON) or 1/0 (hand-written PUT);
        // normalise to ints so the tinyint columns agree on one form.
        foreach (['announcement_bar_enabled', 'maintenance_mode', 'cookie_consent_enabled'] as $bool) {
            if (array_key_exists($bool, $data)) {
                $data[$bool] = $data[$bool] ? 1 : 0;
            }
        }

        return DB::transaction(function () use ($data, $tenantId): StorefrontSettings {
            // Ensure a row exists (upsert semantics on first write).
            $updated = $this->settingsRepository->updateForTenant($tenantId, $data);

            if ($updated !== null) {
                return $updated;
            }

            $this->settingsRepository->createForTenant($tenantId, $data);

            return $this->settingsRepository->findByTenantId($tenantId);
        });
    }
}
