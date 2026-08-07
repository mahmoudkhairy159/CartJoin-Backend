<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\UserGroup;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreUserGroupRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
