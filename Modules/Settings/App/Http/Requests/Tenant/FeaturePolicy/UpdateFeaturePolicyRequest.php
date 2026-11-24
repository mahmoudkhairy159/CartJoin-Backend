<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateFeaturePolicyRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'master_enabled' => ['required', 'boolean'],
            'default_enabled' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
