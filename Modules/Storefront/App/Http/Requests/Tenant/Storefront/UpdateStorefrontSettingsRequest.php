<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Storefront\App\Support\AnnouncementPages;

/**
 * REQ-073-001 / 002 — a Tenant Admin writes their OWN storefront settings.
 *
 * `tenant_id` is resolved from guard context by the controller; a `tenant_id`
 * in the body is stripped by the service, never honoured (Principle I).
 *
 * `home_config` is validated structurally — the small, well-defined initial
 * schema from research R5: an ordered list of sections, each with a `type` in
 * the allowed set and the references needed to compose it.
 */
class UpdateStorefrontSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'guest_checkout_enabled' => ['sometimes', 'boolean'],
            'announcement_bar_enabled' => ['sometimes', 'boolean'],
            'announcement_bar_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'announcement_bar_url' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Rule::anyOf(['url:http,https', 'regex:~^/(?!/)[^\x00-\x20\x5c\x7f]*\z~']),
            ],
            'announcement_bar_pages' => ['sometimes', 'nullable', 'array', 'list', 'max:'.count(AnnouncementPages::keys())],
            'announcement_bar_pages.*' => ['required', 'string', 'distinct:strict', Rule::in(AnnouncementPages::keys())],
            'announcement_bar_expires_at' => ['sometimes', 'nullable', 'date'],
            'maintenance_mode' => ['sometimes', 'boolean'],
            'maintenance_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'cookie_consent_enabled' => ['sometimes', 'boolean'],
            'footer_copyright_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'social_links' => ['sometimes', 'nullable', 'array'],
            'social_links.*' => ['required', 'url:http,https', 'max:2048'],
            'favicon' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'logo' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'home_config' => ['sometimes', 'nullable', 'array'],
            'home_config.sections' => ['sometimes', 'array'],
            'home_config.sections.*.type' => ['required_with:home_config.sections', 'string', Rule::in([
                'banner_placement',
                'featured_category',
                'featured_products',
            ])],
            'home_config.sections.*.placement' => ['sometimes', 'string', 'max:100'],
            'home_config.sections.*.category_id' => ['sometimes', 'integer', 'min:1'],
            'home_config.sections.*.label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'home_config.sections.*.limit' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedSettings(): array
    {
        return $this->safe()->except(['tenant_id']);
    }
}
