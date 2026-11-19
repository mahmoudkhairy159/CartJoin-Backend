<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Resources\Admin\Storefront;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Storefront\App\Models\StorefrontSettings;

/**
 * Full settings for the Admin oversight surface (REQ-073-001). Includes
 * maintenance_mode and home_config. `tenant_id` is deliberately omitted — a
 * platform admin sees the tenant via the `?tenant_id=` query, never in-body.
 *
 * @mixin StorefrontSettings
 */
class StorefrontSettingsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'guest_checkout_enabled' => (bool) $this->guest_checkout_enabled,
            'announcement_bar_enabled' => (bool) $this->announcement_bar_enabled,
            'announcement_bar_text' => $this->announcement_bar_text,
            'announcement_bar_url' => $this->announcement_bar_url,
            'announcement_bar_pages' => $this->announcement_bar_pages,
            'announcement_bar_expires_at' => $this->announcement_bar_expires_at?->toIso8601String(),
            'maintenance_mode' => (bool) $this->maintenance_mode,
            'maintenance_message' => $this->maintenance_message,
            'cookie_consent_enabled' => (bool) $this->cookie_consent_enabled,
            'footer_copyright_text' => $this->footer_copyright_text,
            'social_links' => $this->social_links,
            'custom_css' => $this->custom_css,
            'favicon_url' => $this->favicon_url,
            'logo_url' => $this->logo_url,
            'og_default_image_url' => $this->og_default_image_url,
            'home_config' => $this->home_config,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
