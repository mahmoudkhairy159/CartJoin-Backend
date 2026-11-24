<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateFeaturePolicySubjectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'vendor_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'enabled' => $this->isMethod('DELETE') ? ['missing'] : ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
