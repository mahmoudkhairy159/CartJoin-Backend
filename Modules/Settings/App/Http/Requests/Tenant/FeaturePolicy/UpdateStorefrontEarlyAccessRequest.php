<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateStorefrontEarlyAccessRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['opted_in' => ['required', 'boolean']];
    }
}
