<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\CoreConfig;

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
}
