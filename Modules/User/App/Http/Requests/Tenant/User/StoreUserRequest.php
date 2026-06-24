<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Enums\UserTypeEnum;

class StoreUserRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:6', 'max:256'],
            'username' => ['nullable', 'string', 'min:6', 'max:256', 'unique:users,username'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:users,phone',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:256',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'address' => ['required', 'string', 'max:1000'],
            'address_latitude' => ['required', 'numeric', 'between:-90,90'],
            'address_longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],

            'type' => ['required', 'integer', Rule::in(UserTypeEnum::getValues())],

        ];
    }
}
