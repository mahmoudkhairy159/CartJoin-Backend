<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\UserAddress;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Enums\UserAddressType;

class StoreUserAddressRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * user_id and tenant_id are intentionally NOT accepted from the body —
     * they are resolved from guard context in the service (Constitution
     * Principle I).
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'integer', Rule::in(UserAddressType::getValues())],
            'label' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'city_id' => ['nullable', 'integer'],
            'state_id' => ['nullable', 'integer'],
            'country_id' => ['nullable', 'integer'],
            'postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
