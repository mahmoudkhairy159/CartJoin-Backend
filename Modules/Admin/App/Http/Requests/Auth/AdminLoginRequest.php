<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Auth;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminLoginRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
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

                    if (!$exists) {
                        $fail('The selected username/email is invalid.');
                    }
                }
            ],
            'password' => ['required']
        ];
    }

    /**
     * Get custom attribute names for validation messages
     */
    public function attributes(): array
    {
        return [
            'identity' => 'username/email',
        ];
    }
}
