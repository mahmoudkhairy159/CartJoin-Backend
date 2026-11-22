<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\PlatformSetting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Settings\App\Services\PlatformSettingService;

/**
 * One registry entry merged with its persisted value, for the Admin surface.
 *
 * The resource is fed the array produced by PlatformSettingService::all(),
 * where an encrypted key's value has ALREADY been masked. The mask is
 * re-asserted here so that a future caller passing a raw row into this
 * resource still cannot leak the plaintext (REQ-032-008).
 */
class PlatformSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $setting = (array) $this->resource;

        return [
            'key' => $setting['key'] ?? null,
            'type' => $setting['type'] ?? null,
            'section' => $setting['section'] ?? null,
            'display_name' => $setting['display_name'] ?? null,
            'source' => $setting['source'] ?? 'default',
            'is_encrypted' => (bool) ($setting['is_encrypted'] ?? false),
            'value' => ($setting['is_encrypted'] ?? false) && ($setting['value'] ?? null) !== null
                ? PlatformSettingService::MASKED
                : ($setting['value'] ?? null),
            ...(($setting['is_encrypted'] ?? false) ? [
                'is_configured' => (bool) ($setting['is_configured'] ?? false),
                'secret_status' => $setting['secret_status'] ?? 'not_configured',
            ] : []),
        ];
    }
}
