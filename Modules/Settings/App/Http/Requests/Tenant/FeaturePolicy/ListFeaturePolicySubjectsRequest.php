<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListFeaturePolicySubjectsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'search' => ['nullable', 'string', 'max:120'],
        ];
    }
}
