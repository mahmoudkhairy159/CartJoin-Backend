<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Auth;

use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AuthUpdateAdminRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'min:6', 'max:256'],
            'username' => ['required', 'string', 'min:6', 'max:256', 'unique:admins,username,' . Auth::id()],
            'email' => ['required', 'email', 'unique:admins,email,' . Auth::id()],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:admins,phone,' . Auth::id(),
            ],
            'birth_date' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:5000'],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'max:256',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'
            ],

        ];
    }
}
