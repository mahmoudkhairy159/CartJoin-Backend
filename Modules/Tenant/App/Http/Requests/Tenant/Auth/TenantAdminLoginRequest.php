<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Auth;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TenantAdminLoginRequest extends BaseFormRequest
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
                    $exists = DB::table('tenant_admins')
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
}
