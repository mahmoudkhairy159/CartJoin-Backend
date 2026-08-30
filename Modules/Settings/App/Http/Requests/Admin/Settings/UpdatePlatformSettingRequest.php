<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-001 — typed validation for platform settings writes.
 *
 * Rules-from-registry, unknown-key 422 and empty-payload 422 all come from
 * Core's ValidatesRegistryPayload, the one implementation shared with the
 * tenant settings requests and with Core's own config endpoint.
 */
class UpdatePlatformSettingRequest extends BaseFormRequest
{
    use ValidatesRegistryPayload;

    protected function registryPath(): string
    {
        return SettingsRegistry::path(SettingsRegistry::SCOPE_PLATFORM);
    }

    protected function registryUnknownKeyMessage(): string
    {
        return 'settings::app.validation.unknown-key';
    }

    protected function registryEmptyPayloadMessage(): ?string
    {
        return 'settings::app.validation.empty-payload';
    }

    public function rules(): array
    {
        return $this->registryRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateRegistryPayload($validator);
        });
    }
}
