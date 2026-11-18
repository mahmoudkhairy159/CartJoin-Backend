<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StorefrontDesignRevisionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
