<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload;
use Modules\Settings\App\Http\Requests\Concerns\ValidatesShippingOrigin;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-002 (Admin surface) — a Platform Admin may write ANY registered
 * tenant key for ANY tenant. The tenant is addressed by the route's {id}
 * segment; `tenant_id` in the body is never read.
 */
class UpdateTenantSettingRequest extends BaseFormRequest
{
    use ValidatesRegistryPayload, ValidatesShippingOrigin;

    protected function registryPath(): string
    {
        return SettingsRegistry::path(SettingsRegistry::SCOPE_TENANT);
    }

    protected function registryUnknownKeyMessage(): string
    {
        return 'settings::app.validation.unknown-key';
    }

    protected function registryEmptyPayloadMessage(): ?string
    {
        return 'settings::app.validation.empty-payload';
    }

    /**
     * @return array<int, string>
     */
    protected function registryIgnoredKeys(): array
    {
        return ['tenant_id'];
    }

    public function rules(): array
    {
        return $this->registryRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateRegistryPayload($validator);
            $this->validateShippingOrigin($validator);
        });
    }

    /**
     * Strip `tenant_id` even if a client sends it — the target tenant comes
     * from the route, never the body (Constitution Principle I).
     *
     * @return array<string, mixed>
     */
    public function validatedSettings(): array
    {
        return $this->safe()->except(['tenant_id']);
    }
}
