<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\UserAddress;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Enums\UserAddressType;

final class ListUserAddressesRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('user-api') !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:500'],
            'type' => ['nullable', 'integer', Rule::in(UserAddressType::getValues())],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
