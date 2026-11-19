<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Storefront\App\Repositories\StorefrontSettingsRepository;
use Modules\Storefront\App\Support\AnnouncementPages;

/**
 * Storefront-wide configuration for one tenant (REQ-073-001 / 002).
 *
 * Each tenant has exactly one settings row (`unique(tenant_id)`). `get()`
 * upserts a default row on first access; `update()` persists announcement bar,
 * maintenance mode/message, cookie consent, copyright, social links, branding,
 * and the `home_config` layout. A `tenant_id` in the payload is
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

        if (array_key_exists('announcement_bar_pages', $data)) {
            $data['announcement_bar_page_mask'] = AnnouncementPages::toMask($data['announcement_bar_pages'] ?? []);
            unset($data['announcement_bar_pages']);
        }
        if (isset($data['announcement_bar_expires_at'])) {
            $data['announcement_bar_expires_at'] = Date::parse($data['announcement_bar_expires_at'], 'UTC')->utc();
        }

        return DB::transaction(function () use ($data, $tenantId): StorefrontSettings {
            $updated = $this->settingsRepository->updateForTenant($tenantId, $data)
                ?? $this->settingsRepository->createForTenant($tenantId, $data);

            DB::afterCommit(fn () => app(StorefrontCompositionServiceInterface::class)->flushForTenant($tenantId));

            return $updated;
        });
    }
}
