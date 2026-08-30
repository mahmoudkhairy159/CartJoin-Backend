<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\CoreConfig;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload;
use Modules\Core\App\Repositories\CoreConfigRepository;

/**
 * Validation for a `core_config` bulk update.
 *
 * Both rules — per-key validation from the registry, and a 422 (not a silent
 * drop) for an unregistered key — come from ValidatesRegistryPayload, the same
 * trait the Settings module's update requests use. Without the unknown-key
 * check the two behaviours combine into a silent failure: a typo'd key passes
 * validation, is then dropped by CoreConfigRepository::updateConfigs(), and the
 * caller receives a 200 for a write that never happened.
 *
 * An EMPTY payload stays a 200 no-op here (the trait's default), unlike the
 * Settings surfaces which 422 it — the admin config client is already
 * integrated against that behaviour.
 */
class UpdateCoreConfigRequest extends BaseFormRequest
{
    use ValidatesRegistryPayload;

    protected function registryPath(): string
    {
        return CoreConfigRepository::REGISTRY;
    }

    protected function registryUnknownKeyMessage(): string
    {
        return 'core::app.configs.unknown-key';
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
