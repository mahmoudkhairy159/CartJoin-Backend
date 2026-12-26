<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Storefront\App\Contracts\StorefrontDesignRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignRevisionInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontSettings;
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
    private const BOOLEAN_FIELDS = ['announcement_bar_enabled', 'maintenance_mode', 'cookie_consent_enabled', 'guest_checkout_enabled'];

    private const FOOTER_FIELDS = ['footer_copyright_text', 'social_links'];

    public function __construct(
        protected StorefrontSettingsRepositoryInterface $settingsRepository,
        protected ReferenceDataCache $cache,
        protected SettingRevisions $revisions,
        protected StorefrontDesignRevisionInterface $designRevisions,
        protected StorefrontDesignRepositoryInterface $designs,
    ) {}

    public function get(int $tenantId): StorefrontSettings
    {
        $existing = $this->settingsRepository->findByTenantId($tenantId);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($tenantId): StorefrontSettings {
            $this->settingsRepository->lockTenant($tenantId);

            return $this->settingsRepository->findByTenantId($tenantId) ?? $this->settingsRepository->createForTenant($tenantId, [
                'guest_checkout_enabled' => $this->settingsRepository->legacyGuestCheckoutDefault($tenantId),
            ]);
        });
    }

    public function guestCheckoutPreference(int $tenantId): ?bool
    {
        $settings = $this->settingsRepository->findByTenantId($tenantId);

        return $settings === null ? null : (bool) $settings->guest_checkout_enabled;
    }

    public function editorSettings(int $tenantId): StorefrontSettings
    {
        $settings = $this->get($tenantId);
        $design = $this->designs->findForTenant($tenantId);

        return $settings->fill(($design?->draft['footer'] ?? $design?->published['footer'] ?? []));
    }

    public function update(array $data, int $tenantId, ?int $expectedRevision = null): StorefrontSettings
    {
        // A body-supplied tenant_id is never honoured (Principle I).
        unset($data['tenant_id']);

        // Booleans arrive as true/false (JSON) or 1/0 (hand-written PUT);
        // normalise to ints so the tinyint columns agree on one form.
        foreach (self::BOOLEAN_FIELDS as $bool) {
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

        return DB::transaction(function () use ($data, $tenantId, $expectedRevision): StorefrontSettings {
            $this->settingsRepository->lockTenant($tenantId);
            $head = $this->revisions->lock('storefront', $tenantId, $expectedRevision);
            $before = $this->settingsRepository->findByTenantId($tenantId)
                ?? new StorefrontSettings(['guest_checkout_enabled' => $this->settingsRepository->legacyGuestCheckoutDefault($tenantId)]);

            $footer = array_intersect_key($data, array_flip(self::FOOTER_FIELDS));
            $live = array_diff_key($data, $footer);
            $settings = $this->settingsRepository->updateForTenant($tenantId, $live)
                ?? $this->settingsRepository->createForTenant($tenantId, $live + ['guest_checkout_enabled' => $before->guest_checkout_enabled]);
            if ($footer !== []) {
                $design = $this->designs->lockForTenant($tenantId);
                $previous = ($design->draft['footer'] ?? $design->published['footer'] ?? [])
                    + $before->only(self::FOOTER_FIELDS);
                $next = array_replace($previous, $footer);
                if ($next !== $previous) {
                    $draft = $design->draft;
                    $draft['footer'] = $next;
                    $design->update(['draft' => $draft, 'revision' => $design->revision + 1]);
                }
                $before->fill($previous);
                $settings->fill($next);
            }

            if (array_key_exists('guest_checkout_enabled', $data)) {
                $enabled = (bool) $settings->guest_checkout_enabled;
                if ($this->settingsRepository->mirrorGuestCheckoutToLegacy($tenantId, (int) $enabled)) {
                    $this->cache->invalidate('tenant-settings', $tenantId);
                }
                if ((bool) $before->guest_checkout_enabled !== $enabled) {
                    $this->revisions->lock('tenant', $tenantId, null)->increment('revision');
                }
            }

            $changes = [];
            foreach (array_keys($data) as $column) {
                $key = $column === 'announcement_bar_page_mask' ? 'announcement_bar_pages' : $column;
                $old = $this->historyValue($before, $key);
                $new = $this->historyValue($settings, $key);
                if ($old !== $new) {
                    $changes[$key] = ['old' => $old, 'new' => $new];
                }
            }
            $this->revisions->record($head, $changes);
            if (isset($changes['home_config'])) {
                $this->designRevisions->advanceRevision($tenantId);
            }

            return $settings;
        });
    }

    private function historyValue(StorefrontSettings $settings, string $key): mixed
    {
        return match (true) {
            in_array($key, self::BOOLEAN_FIELDS, true) => (bool) $settings->getAttribute($key),
            $key === 'announcement_bar_expires_at' => $settings->announcement_bar_expires_at?->toIso8601String(),
            default => $settings->getAttribute($key),
        };
    }
}
