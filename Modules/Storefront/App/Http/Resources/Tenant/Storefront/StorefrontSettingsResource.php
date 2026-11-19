<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Resources\Tenant\Storefront;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Storefront\App\Models\StorefrontSettings;

/**
 * Full settings for the acting tenant's own surface (REQ-073-001). Includes
 * maintenance_mode and home_config. `tenant_id` is omitted (the tenant is the
 * authenticated one; surfacing its id would be a Principle-I leak).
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
            'favicon' => $this->favicon,
            'favicon_url' => $this->favicon_url,
            'logo' => $this->logo,
            'logo_url' => $this->logo_url,
            'home_config' => $this->home_config,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
