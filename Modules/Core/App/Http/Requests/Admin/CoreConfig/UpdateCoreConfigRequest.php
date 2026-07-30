<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\CoreConfig;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateCoreConfigRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        $requestConfigs = request()->all();
        $configs = config('core_config');

        foreach ($requestConfigs as $key => $requestConfig) {
            if (array_key_exists($key, $configs)) {
                $config = $configs[$key];
                $rules[$key] = $config['validation'];
            }
        }

        return $rules;
    }

    /**
     * Reject unregistered config keys.
     *
     * rules() above can only build rules for keys that exist in the
     * `core_config` registry, and CoreConfigRepository::updateConfigs()
     * likewise skips anything not in the registry. Without this check the two
     * behaviours combine into a silent failure: a typo'd or unknown key passes
     * validation, is then dropped by the repository, and the caller receives a
     * 200 for a write that never happened. Surfacing it as a 422 makes the
     * refusal explicit — the same rule Modules/Settings' registry enforces.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $configs = config('core_config');

            foreach (array_keys($this->all()) as $key) {
                if (! array_key_exists($key, $configs)) {
                    $validator->errors()->add(
                        (string) $key,
                        __('core::app.configs.unknown-key', ['key' => (string) $key])
                    );
                }
            }
        });
    }
}
