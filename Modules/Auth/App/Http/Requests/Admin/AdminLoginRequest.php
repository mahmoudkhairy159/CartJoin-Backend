<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Admin;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminLoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $exists = DB::table('admins')
                        ->where('email', $value)
                        ->orWhere('username', $value)
                        ->exists();

                    if (! $exists) {
                        $fail('The selected username/email is invalid.');
                    }
                },
            ],
            'password' => ['required'],
        ];
    }

    public function attributes(): array
    {
        return [
            'identity' => 'username/email',
        ];
    }
}
